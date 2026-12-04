package main

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/http/cookiejar"
	"net/url"
	"os"
	"path/filepath"
	"strings"
	"sync"
	"time"

	"git.sr.ht/~jackmordaunt/go-toast/v2"
	"github.com/wailsapp/wails/v2/pkg/runtime"
)

const defaultServerURL = "https://tasks.crewdev.ru"

// AppConfig stores persistent desktop preferences and auth session.
type AppConfig struct {
	ServerURL            string `json:"server_url"`
	Token                string `json:"token"`
	UserJSON             string `json:"user_json"`
	Theme                string `json:"theme"` // "dark" | "light"
	SoundEnabled         bool   `json:"sound_enabled"`
	NotificationsEnabled bool   `json:"notifications_enabled"`
	MinimizeToTray       bool   `json:"minimize_to_tray"`
}

// App is the main Wails application backend.
type App struct {
	ctx        context.Context
	mu         sync.RWMutex
	cfg        AppConfig
	cfgPath    string
	httpClient *http.Client
}

// NewApp creates a new App instance with persistent config and pooled HTTP client.
func NewApp() *App {
	jar, _ := cookiejar.New(nil)
	a := &App{
		httpClient: &http.Client{
			Timeout: 30 * time.Second,
			Jar:     jar,
			Transport: &http.Transport{
				MaxIdleConns:        32,
				MaxIdleConnsPerHost: 16,
				IdleConnTimeout:     90 * time.Second,
			},
		},
	}
	a.loadConfig()
	return a
}

func (a *App) startup(ctx context.Context) {
	a.ctx = ctx
}

func (a *App) configFilePath() string {
	if a.cfgPath != "" {
		return a.cfgPath
	}
	dir, err := os.UserConfigDir()
	if err != nil {
		dir = os.TempDir()
	}
	appDir := filepath.Join(dir, "CrewDevTaskManager")
	_ = os.MkdirAll(appDir, 0o755)
	a.cfgPath = filepath.Join(appDir, "config.json")
	return a.cfgPath
}

func (a *App) loadConfig() {
	a.mu.Lock()
	defer a.mu.Unlock()

	a.cfg = AppConfig{
		ServerURL:            defaultServerURL,
		Theme:                "dark",
		SoundEnabled:         true,
		NotificationsEnabled: true,
		MinimizeToTray:       true,
	}

	raw, err := os.ReadFile(a.configFilePath())
	if err != nil {
		return
	}
	var loaded AppConfig
	if err := json.Unmarshal(raw, &loaded); err == nil {
		if loaded.ServerURL != "" {
			a.cfg.ServerURL = strings.TrimRight(loaded.ServerURL, "/")
		}
		a.cfg.Token = loaded.Token
		a.cfg.UserJSON = loaded.UserJSON
		if loaded.Theme == "light" || loaded.Theme == "dark" {
			a.cfg.Theme = loaded.Theme
		}
		a.cfg.SoundEnabled = loaded.SoundEnabled
		a.cfg.NotificationsEnabled = loaded.NotificationsEnabled
		a.cfg.MinimizeToTray = loaded.MinimizeToTray
	}
}

func (a *App) saveConfigLocked() error {
	data, err := json.MarshalIndent(a.cfg, "", "  ")
	if err != nil {
		return err
	}
	return os.WriteFile(a.configFilePath(), data, 0o600)
}

// GetConfig returns the current persisted configuration to the frontend.
func (a *App) GetConfig() AppConfig {
	a.mu.RLock()
	defer a.mu.RUnlock()
	return a.cfg
}

// SaveSession persists the auth token and user JSON.
func (a *App) SaveSession(token string, userJSON string) error {
	a.mu.Lock()
	defer a.mu.Unlock()
	a.cfg.Token = token
	a.cfg.UserJSON = userJSON
	return a.saveConfigLocked()
}

// ClearSession removes the stored auth token and user JSON.
func (a *App) ClearSession() error {
	a.mu.Lock()
	defer a.mu.Unlock()
	a.cfg.Token = ""
	a.cfg.UserJSON = ""
	return a.saveConfigLocked()
}

// UpdateSettings updates server URL, theme, sound, and notification preferences.
func (a *App) UpdateSettings(serverURL string, theme string, soundEnabled bool, notificationsEnabled bool) AppConfig {
	a.mu.Lock()
	defer a.mu.Unlock()
	if trimmed := strings.TrimSpace(strings.TrimRight(serverURL, "/")); trimmed != "" {
		a.cfg.ServerURL = trimmed
	}
	if theme == "light" || theme == "dark" {
		a.cfg.Theme = theme
	}
	a.cfg.SoundEnabled = soundEnabled
	a.cfg.NotificationsEnabled = notificationsEnabled
	_ = a.saveConfigLocked()
	return a.cfg
}

// OpenExternal opens a URL in the system default browser.
func (a *App) OpenExternal(rawURL string) {
	if a.ctx != nil && rawURL != "" {
		runtime.BrowserOpenURL(a.ctx, rawURL)
	}
}

// WindowMinimize minimizes the desktop window.
func (a *App) WindowMinimize() {
	if a.ctx != nil {
		runtime.WindowMinimise(a.ctx)
	}
}

// WindowToggleMaximise toggles maximized state.
func (a *App) WindowToggleMaximise() {
	if a.ctx != nil {
		runtime.WindowToggleMaximise(a.ctx)
	}
}

// WindowClose quits or hides the window.
func (a *App) WindowClose() {
	if a.ctx != nil {
		runtime.Quit(a.ctx)
	}
}

// SetWindowTitle updates the native window title (e.g. with unread count).
func (a *App) SetWindowTitle(title string) {
	if a.ctx != nil && title != "" {
		runtime.WindowSetTitle(a.ctx, title)
	}
}

// NotifySystem sends a native OS desktop notification.
func (a *App) NotifySystem(title string, body string) {
	a.mu.RLock()
	enabled := a.cfg.NotificationsEnabled
	a.mu.RUnlock()
	if !enabled {
		return
	}
	go func() {
		n := toast.Notification{
			AppID: "CrewDev TaskManager",
			Title: title,
			Body:  body,
		}
		if err := n.Push(); err != nil {
			// Fallback to Windows PowerShell AUMID when app is running portable without Start Menu shortcut
			fallback := toast.Notification{
				AppID: `{1AC14E77-02E7-4E5D-B744-2EB1AE5198B7}\WindowsPowerShell\v1.0\powershell.exe`,
				Title: title,
				Body:  body,
			}
			_ = fallback.Push()
		}
	}()
}

// DownloadFile prompts the user to save an attachment from the server via Go HTTP client.
func (a *App) DownloadFile(relOrAbsURL string, suggestedName string) (string, error) {
	if a.ctx == nil {
		return "", fmt.Errorf("app context not ready")
	}
	savePath, err := runtime.SaveFileDialog(a.ctx, runtime.SaveDialogOptions{
		DefaultFilename: suggestedName,
		Title:           "Сохранить файл",
	})
	if err != nil || savePath == "" {
		return "", err
	}

	a.mu.RLock()
	base := a.cfg.ServerURL
	token := a.cfg.Token
	a.mu.RUnlock()

	target := relOrAbsURL
	if !strings.HasPrefix(target, "http://") && !strings.HasPrefix(target, "https://") {
		if !strings.HasPrefix(target, "/") {
			target = "/" + target
		}
		target = base + target
	}

	req, err := http.NewRequest(http.MethodGet, target, nil)
	if err != nil {
		return "", err
	}
	if token != "" {
		req.Header.Set("Authorization", "Bearer "+token)
	}

	resp, err := a.httpClient.Do(req)
	if err != nil {
		return "", err
	}
	defer resp.Body.Close()

	if resp.StatusCode >= 400 {
		return "", fmt.Errorf("download failed: HTTP %d", resp.StatusCode)
	}

	out, err := os.Create(savePath)
	if err != nil {
		return "", err
	}
	defer out.Close()

	if _, err := io.Copy(out, resp.Body); err != nil {
		return "", err
	}
	return savePath, nil
}

// ProxyHandler forwards /__proxy/* to ServerURL with Bearer token (eliminating CORS)
// and /__portal/* (plus Portal asset/web paths like /admin, /css, /js, /vendor, /storage, /login)
// to ServerURL stripping X-Frame-Options so the full web portal embeds cleanly.
func (a *App) ProxyHandler() http.Handler {
	isPortalAssetOrRoute := func(p string, referer string) bool {
		if strings.HasPrefix(p, "/__portal") {
			return true
		}
		if strings.Contains(referer, "/__portal") {
			return true
		}
		prefixes := []string{"/admin", "/login", "/logout", "/css/", "/js/", "/vendor/", "/images/", "/storage/", "/orchid/", "/call/"}
		for _, pre := range prefixes {
			if p == pre || strings.HasPrefix(p, pre) {
				return true
			}
		}
		return false
	}

	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		isAPI := strings.HasPrefix(r.URL.Path, "/__proxy/")
		isPortal := !isAPI && isPortalAssetOrRoute(r.URL.Path, r.Header.Get("Referer"))
		if !isAPI && !isPortal {
			http.NotFound(w, r)
			return
		}

		a.mu.RLock()
		base := a.cfg.ServerURL
		token := a.cfg.Token
		a.mu.RUnlock()

		var targetPath string
		if isAPI {
			targetPath = strings.TrimPrefix(r.URL.Path, "/__proxy")
		} else if strings.HasPrefix(r.URL.Path, "/__portal") {
			targetPath = strings.TrimPrefix(r.URL.Path, "/__portal")
			if targetPath == "" {
				targetPath = "/"
			}
		} else {
			targetPath = r.URL.Path
		}

		targetURL := base + targetPath
		if r.URL.RawQuery != "" {
			targetURL += "?" + r.URL.RawQuery
		}

		var bodyReader io.Reader
		if r.Body != nil && r.Method != http.MethodGet && r.Method != http.MethodHead {
			bodyBytes, err := io.ReadAll(r.Body)
			if err != nil {
				http.Error(w, err.Error(), http.StatusBadGateway)
				return
			}
			if len(bodyBytes) > 0 {
				bodyReader = bytes.NewReader(bodyBytes)
			}
		}

		req, err := http.NewRequestWithContext(r.Context(), r.Method, targetURL, bodyReader)
		if err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		// Copy safe headers
		for k, vals := range r.Header {
			lk := strings.ToLower(k)
			if lk == "host" || lk == "origin" || lk == "referer" || lk == "connection" || lk == "content-length" || lk == "accept-encoding" {
				continue
			}
			for _, v := range vals {
				req.Header.Add(k, v)
			}
		}

		if isAPI && token != "" && req.Header.Get("Authorization") == "" {
			req.Header.Set("Authorization", "Bearer "+token)
		}

		// Set Origin/Referer to match target server for Laravel CSRF/Sanctum
		if parsed, err := url.Parse(base); err == nil {
			req.Host = parsed.Host
			req.Header.Set("Origin", base)
			req.Header.Set("Referer", base+targetPath)
		}

		resp, err := a.httpClient.Do(req)
		if err != nil {
			http.Error(w, err.Error(), http.StatusBadGateway)
			return
		}
		defer resp.Body.Close()

		for k, vals := range resp.Header {
			lk := strings.ToLower(k)
			if lk == "x-frame-options" || lk == "content-security-policy" || lk == "transfer-encoding" || lk == "content-length" {
				continue
			}
			if lk == "set-cookie" {
				// Strip Domain and Secure so WebView2 on wails.localhost accepts session/XSRF cookies
				for _, v := range vals {
					cleaned := strings.ReplaceAll(v, "; Secure", "")
					cleaned = strings.ReplaceAll(cleaned, "; secure", "")
					if idx := strings.Index(strings.ToLower(cleaned), "; domain="); idx != -1 {
						rest := cleaned[idx+9:]
						if semi := strings.Index(rest, ";"); semi != -1 {
							cleaned = cleaned[:idx] + rest[semi:]
						} else {
							cleaned = cleaned[:idx]
						}
					}
					w.Header().Add(k, cleaned)
				}
				continue
			}
			for _, v := range vals {
				w.Header().Add(k, v)
			}
		}

		// Rewrite absolute redirects to stay inside /__portal
		if isPortal {
			if loc := resp.Header.Get("Location"); loc != "" {
				if strings.HasPrefix(loc, base) {
					w.Header().Set("Location", "/__portal"+strings.TrimPrefix(loc, base))
				}
			}
		}

		w.WriteHeader(resp.StatusCode)
		_, _ = io.Copy(w, resp.Body)
	})
}

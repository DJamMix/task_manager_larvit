<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Приглашение — {{ config('app.name') }}</title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: #0e1621;
      color: #f5f5f5;
    }
    .card {
      width: 100%;
      max-width: 420px;
      background: #17212b;
      border: 1px solid rgba(255,255,255,0.1);
      border-radius: 16px;
      padding: 28px;
    }
    h1 { margin: 0 0 8px; font-size: 20px; }
    p { margin: 0 0 18px; color: #8b9bb4; font-size: 13.5px; line-height: 1.45; }
    label { display: block; font-size: 12px; font-weight: 600; color: #8b9bb4; margin-bottom: 5px; }
    input {
      width: 100%; height: 40px; padding: 0 12px; border-radius: 10px;
      border: 1px solid rgba(255,255,255,0.14); background: #242f3d; color: #fff;
      font-size: 14px; margin-bottom: 14px; outline: none;
    }
    input:focus { border-color: #3390ec; }
    button, .btn {
      display: inline-flex; align-items: center; justify-content: center;
      width: 100%; height: 42px; border-radius: 10px; border: 0;
      background: #3390ec; color: #fff; font-size: 14px; font-weight: 600;
      cursor: pointer; text-decoration: none;
    }
    button:hover, .btn:hover { background: #2b7cd3; }
    .err {
      padding: 10px 12px; border-radius: 10px;
      background: rgba(229, 83, 75, 0.16); color: #f87171;
      font-size: 13px; margin-bottom: 14px;
    }
    .ok {
      padding: 12px 14px; border-radius: 10px;
      background: rgba(79, 174, 78, 0.16); color: #6ee7b7;
      font-size: 13.5px; margin-bottom: 16px;
    }
  </style>
</head>
<body>
  <div class="card">
    @if($done)
      <h1>Регистрация завершена</h1>
      <div class="ok">
        Добро пожаловать, {{ $user->name ?? '' }}! Ваш аккаунт создан. Вы можете войти в десктопное приложение или веб-версию со своим email и паролем.
      </div>
      <a class="btn" href="{{ url('/admin/chats') }}">Перейти в чаты</a>
    @elseif(!$valid)
      <h1>Ссылка недействительна</h1>
      <p>{{ $reason }}</p>
      <a class="btn" href="{{ url('/') }}">На главную</a>
    @else
      <h1>Регистрация по приглашению</h1>
      <p>Создайте аккаунт для общения в чатах. Ссылка одноразовая и действует до {{ $expiresAt?->format('H:i') }}.</p>

      @if($errors->any())
        <div class="err">{{ $errors->first() }}</div>
      @endif

      <form method="POST" action="{{ route('invites.register', $token) }}">
        @csrf
        <label>Ваше имя</label>
        <input name="name" value="{{ old('name') }}" placeholder="Иван Петров" required />

        <label>Email</label>
        <input name="email" type="email" value="{{ old('email') }}" placeholder="name@example.com" required />

        <label>Пароль (минимум 6 символов)</label>
        <input name="password" type="password" required />

        <label>Повторите пароль</label>
        <input name="password_confirmation" type="password" required />

        <button type="submit">Зарегистрироваться</button>
      </form>
    @endif
  </div>
</body>
</html>

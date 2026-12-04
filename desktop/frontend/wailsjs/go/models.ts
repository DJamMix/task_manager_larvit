export namespace main {
	
	export class AppConfig {
	    server_url: string;
	    token: string;
	    user_json: string;
	    theme: string;
	    sound_enabled: boolean;
	    notifications_enabled: boolean;
	    minimize_to_tray: boolean;
	
	    static createFrom(source: any = {}) {
	        return new AppConfig(source);
	    }
	
	    constructor(source: any = {}) {
	        if ('string' === typeof source) source = JSON.parse(source);
	        this.server_url = source["server_url"];
	        this.token = source["token"];
	        this.user_json = source["user_json"];
	        this.theme = source["theme"];
	        this.sound_enabled = source["sound_enabled"];
	        this.notifications_enabled = source["notifications_enabled"];
	        this.minimize_to_tray = source["minimize_to_tray"];
	    }
	}

}


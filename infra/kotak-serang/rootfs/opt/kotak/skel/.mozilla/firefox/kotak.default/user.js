// Kotak Serang Firefox defaults: open the booth, no telemetry, no updates, Burp proxy ready.
user_pref("browser.startup.homepage", "http://sasaran:8080/");
user_pref("browser.startup.page", 1);
user_pref("browser.aboutwelcome.enabled", false);
user_pref("browser.shell.checkDefaultBrowser", false);
user_pref("datareporting.policy.dataSubmissionEnabled", false);
user_pref("toolkit.telemetry.enabled", false);
user_pref("app.update.enabled", false);
user_pref("network.captive-portal-service.enabled", false);
user_pref("network.connectivity-service.enabled", false);
// Proxy off by default; switch to "manual" (1) to send traffic through Burp on 127.0.0.1:8080.
user_pref("network.proxy.type", 0);
user_pref("network.proxy.http", "127.0.0.1");
user_pref("network.proxy.http_port", 8080);
user_pref("network.proxy.allow_hijacking_localhost", true);

"""tests/try.py ADDRESS : installs Matomo through its own pages, brings five weeks of visits and reads the report as a person does; pictures in shots/"""
import datetime, json, os, subprocess, sys, urllib.parse, urllib.request
from playwright.sync_api import sync_playwright

AT = sys.argv[1]; os.makedirs("shots", exist_ok=True); WORD = "Only-for-this-test-1"
def ask(**q):
    q = {"module": "API", "format": "json", "token_auth": TOKEN, "force_api_session": 0, **q}
    return json.load(urllib.request.urlopen(AT + "/index.php", urllib.parse.urlencode(q).encode(), timeout=120))
def console(*a): print(subprocess.run(["docker", "exec", "-u", "www-data", "mt", "./console", *a], capture_output=True, text=True).stdout.strip()[-200:])

n = 0
with sync_playwright() as pw:
    p = pw.chromium.launch().new_page(viewport={"width": 1280, "height": 860}); p.set_default_timeout(60000)
    def shot(name):
        global n
        n += 1; p.screenshot(path=f"shots/{n:02d}-{name}.png", full_page=True)
    try:
        p.goto(AT)
        for step in range(14):
            p.wait_for_load_state(); p.wait_for_timeout(1500); shot("install")
            if p.locator("#login-0").count():
                p.fill("#login-0", "admin"); p.fill("#password-0", WORD); p.fill("#password_bis-0", WORD); p.fill("#email-0", "admin@example.org")
                for c in p.locator("input[type=checkbox]").all():
                    if c.is_checked(): c.uncheck(force=True)
            elif p.locator("#siteName-0").count():
                p.fill("#siteName-0", "Example"); p.fill("#url-0", "https://example.org"); p.locator("#timezone-0").evaluate("e=>0")
                if p.locator("select[name=timezone]").count(): p.locator("select[name=timezone]").select_option("UTC", force=True)
            if p.locator("#login_form_login").count(): break
            go = p.locator("a.btn:visible, input[type=submit]:visible, button[type=submit]:visible, .next-step a:visible").last
            go.click()
        console("plugin:activate", "LaunchReport")
        for k in ("tracking_requests_require_authentication", "new_visit_api_requires_admin"): console("config:set", "--section=Tracker", "--key=" + k, "--value=0")
        TOKEN = ""
        a = ask(method="UsersManager.createAppSpecificTokenAuth", userLogin="admin", passwordConfirmation=WORD, description="test"); TOKEN = a["value"]
        today = datetime.datetime.now(datetime.timezone.utc).date(); day = today - datetime.timedelta(days=9); born = day - datetime.timedelta(days=60)
        print(ask(method="SitesManager.updateSite", idSite=1, startDate=str(born)))
        lines = []; who = 0
        def visits(on, where, many, extra=""):
            global who
            for i in range(many):
                who += 1
                lines.append("?idsite=1&rec=1&url=" + urllib.parse.quote("https://example.org/" + extra, safe="") + "&action_name=Home&_id=%016x&cip=203.0.%d.%d&cdt=%s" % (who, who // 250, who % 250 + 1, urllib.parse.quote(f"{on} {8 + i % 12:02d}:{i % 60:02d}:00")) + ("&urlref=" + urllib.parse.quote(where, safe="") if where else ""))
        for w in range(1, 5):
            on = day - datetime.timedelta(days=7 * w)
            visits(on, "", 10); visits(on, "https://www.google.com/", 6); visits(on, "https://blog.example.net/", 2 if w < 3 else 0)
        visits(day, "", 31); visits(day, "https://www.google.com/", 9); visits(day, "https://news.ycombinator.com/", 24); visits(day, "https://www.producthunt.com/", 17)
        visits(day, "https://www.reddit.com/", 8); visits(day, "https://chatgpt.com/", 3); visits(day, "", 12, "?mtm_campaign=launch-mail")
        visits(day + datetime.timedelta(days=1), "https://news.ycombinator.com/", 5)
        body = json.dumps({"requests": lines, "token_auth": TOKEN}).encode()
        print(urllib.request.urlopen(urllib.request.Request(AT + "/matomo.php", body, {"Content-Type": "application/json"})).read()[:200])
        d = ask(method="LaunchReport.getSources", idSite=1, period="day", date=str(day), filter_limit=-1); print(json.dumps(d)[:1500])
        got = {r["label"]: (r["nb_visits"], r["usual"], r["extra"]) for r in d}
        direct = next(v for k, v in got.items() if k.lower().startswith("direct"))
        assert direct == (31, 10, 21), direct
        assert got["Google"] == (9, 6, 3) and got["blog.example.net"] == (0, 1, -1), got
        assert got["news.ycombinator.com"][2] == 24 and got["Campaign: launch-mail"] == (12, 0, 12), got
        assert sum(v[0] for v in got.values()) == 104, got
        two = ask(method="LaunchReport.getSources", idSite=1, period="range", date=f"{day},{day + datetime.timedelta(days=1)}", filter_limit=-1)
        assert next(r for r in two if r["label"] == "news.ycombinator.com")["nb_visits"] == 29, two
        for period in ("week", "month", "year"): assert isinstance(ask(method="LaunchReport.getSources", idSite=1, period=period, date=str(day)), list), period
        assert len(ask(method="LaunchReport.getSources", idSite=1, period="day", date=f"{day - datetime.timedelta(days=2)},{day}")) == 3
        early = ask(method="LaunchReport.getSources", idSite=1, period="day", date=str(born)); assert early == [], early
        meta = [r for r in ask(method="API.getReportMetadata", idSite=1) if r["module"] == "LaunchReport"]; print(json.dumps(meta)[:700]); assert len(meta) == 1
        print("the API is right")
        p.goto(AT + "/index.php"); p.fill("#login_form_login", "admin"); p.fill("#login_form_password", WORD); p.press("#login_form_password", "Enter"); p.wait_for_timeout(6000)
        q = f"idSite=1&period=day&date={day}"
        p.goto(f"{AT}/index.php?module=CoreHome&action=index&{q}#?{q}&category=Referrers_Referrers&subcategory=LaunchReport_Name"); p.wait_for_timeout(12000); shot("report")
        t = p.inner_text("body"); assert "Above usual" in t or "ABOVE USUAL" in t.upper(), t[:600]
        assert "All sources together: 104 visits, usually 17" in t, t[-900:]
        assert t.index("news.ycombinator.com") < t.index("Google"), "not sorted"
        p.set_viewport_size({"width": 1280, "height": 760}); p.screenshot(path="shots/Launch_report.png")
        print("the page is right")
    except Exception as x:
        shot("error"); print(repr(x)[:1500]); sys.exit(1)

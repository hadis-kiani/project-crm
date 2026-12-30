#!/usr/bin/env python3
"""HTTP smoke test for the install wizard (tests/install_smoke.py).

Walks the real 5-step wizard over HTTP against a local `php -S` server using
SQLite, asserting at each step that the expected screen is rendered, and at
the end that the installer produced app/config.local.php + install.lock and
that index.php no longer redirects to the installer.

Usage: python3 tests/install_smoke.py [base_url]   (default http://127.0.0.1:8765)
Exit code 0 = pass, 1 = fail. Standard library only.
"""
import http.cookiejar
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8765").rstrip("/")

jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


no_redirect_opener = urllib.request.build_opener(
    urllib.request.HTTPCookieProcessor(jar), NoRedirect
)

failures = []


def check(cond, name):
    print(("PASS  " if cond else "FAIL  ") + name)
    if not cond:
        failures.append(name)


def get(path, opener_=opener):
    with opener_.open(BASE + path, timeout=15) as resp:
        return resp.status, resp.read().decode("utf-8", "replace")


def post(path, data):
    body = urllib.parse.urlencode(data).encode()
    req = urllib.request.Request(BASE + path, data=body, method="POST")
    req.add_header("Content-Type", "application/x-www-form-urlencoded")
    with opener.open(req, timeout=15) as resp:
        return resp.status, resp.read().decode("utf-8", "replace")


def csrf(html):
    m = re.search(r'name="csrf_token" value="([^"]+)"', html)
    return m.group(1) if m else ""


# --- Step 1: requirements ------------------------------------------------------
status, html = get("/install.php")
check(status == 200, "Step 1 loads (HTTP 200)")
check("مرحله ۱" in html and "نیازمندی‌ها" in html, "Step 1 shows requirements screen")
token = csrf(html)
check(bool(token), "Step 1 emits a CSRF token")

# --- AJAX DB test endpoint (SQLite readiness) ----------------------------------
status, html = post("/install.php?action=test_db", {
    "csrf_token": token, "driver": "sqlite",
})
check(status == 200 and "SQLite" in html, "DB test endpoint answers for SQLite")

# --- Step 2: database ------------------------------------------------------------
status, html = post("/install.php", {
    "csrf_token": token, "step": "1", "action": "next",
})
check("مرحله ۲" in html and 'name="db_name"' in html, "Step 2 shows database form")
token = csrf(html) or token

status, html = post("/install.php", {
    "csrf_token": token, "step": "2", "action": "next",
    "driver": "sqlite", "db_host": "localhost", "db_port": "3306",
    "db_name": "", "db_user": "", "db_pass": "",
})
check("مرحله ۳" in html and 'name="admin_name"' in html, "Step 2 (SQLite) advances to step 3")
token = csrf(html) or token

# --- Step 3: clinic & admin --------------------------------------------------------
status, html = post("/install.php", {
    "csrf_token": token, "step": "3", "action": "next",
    "clinic_name": "کلینیک تست CI", "clinic_phone": "02112345678",
    "admin_name": "مدیر تست",
    "admin_mobile": "09123456789",
    "admin_password": "SmokePass123!",
    "admin_password_confirm": "SmokePass123!",
})
check("مرحله ۴" in html and "کلینیک تست CI" in html, "Step 3 advances to review with clinic name")
check("09123456789" in html, "Review shows admin mobile")
token = csrf(html) or token

# --- Step 4: install ------------------------------------------------------------------
status, html = post("/install.php", {
    "csrf_token": token, "step": "4", "action": "install",
})
check("نصب با موفقیت انجام شد" in html, "Step 4 installs successfully")
check(bool(re.search(r"[0-9a-f]{32}", html)), "Step 5 shows the generated cron token")

# --- Filesystem + post-install behaviour ---------------------------------------------
import os

root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
check(os.path.isfile(os.path.join(root, "app/config.local.php")), "app/config.local.php was written")
check(os.path.isfile(os.path.join(root, "install.lock")), "install.lock was written")
check(os.path.isfile(os.path.join(root, "storage/database.sqlite")), "SQLite database file was created")

status, html = get("/install.php")
check("قبلاً نصب شده است" in html, "Wizard is locked after installation")

for entry in ("/", "/index.php"):
    label = "app entry %s redirects away from installer" % entry
    try:
        status, _ = get(entry, opener_=no_redirect_opener)
        check(status in (301, 302, 303), "%s (got %s)" % (label, status))
    except urllib.error.HTTPError as e:
        check(e.code in (301, 302, 303), "%s (HTTP %s)" % (label, e.code))

print()
if failures:
    print("SMOKE FAILED (%d): %s" % (len(failures), ", ".join(failures)))
    sys.exit(1)
print("SMOKE OK — install wizard works end to end (SQLite).")

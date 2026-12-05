"""Exercise the session lifecycle on the isolated local coursework database."""
import http.client
import json
import uuid

BASE = "/ink/api/auth/"
username = "test_" + uuid.uuid4().hex[:12]
credentials = {"username": username, "password": "local test password"}


def request(route, expected, payload=None, cookie=None, token=None):
    """Return the decoded response and first cookie after checking its status."""
    headers = {"Content-Type": "application/json"}
    if cookie:
        headers["Cookie"] = cookie
    if token:
        headers["X-CSRF-Token"] = token
    conn = http.client.HTTPConnection("127.0.0.1", 8765, timeout=5)
    conn.request("GET" if payload is None else "POST", BASE + route,
                 None if payload is None else json.dumps(payload), headers)
    response = conn.getresponse()
    body = json.loads(response.read())
    cookie = (response.getheader("Set-Cookie") or "").split(";")[0]
    conn.close()
    assert response.status == expected, (route, response.status, body)
    return body, cookie


guest, original = request("me", 200)
token = guest["csrf_token"]
registered, _ = request("register", 201, dict(credentials, birth_year=1990,
                                              adult_confirmed=True), original, token)
request("login", 403, credentials, original)
request("login", 401, dict(credentials, password="wrong"), original, token)
signed_in, active = request("login", 200, credentials, original, token)
assert active and active != original
assert signed_in["user"] == registered["user"] and signed_in["csrf_token"] != token
assert request("me", 200, cookie=original)[0]["user"] is None
assert request("me", 200, cookie=active)[0] == signed_in
request("logout", 403, {}, active, token)
assert request("me", 200, cookie=active)[0] == signed_in
request("logout", 200, {}, active, signed_in["csrf_token"])
anonymous, fresh = request("me", 200, cookie=active)
assert anonymous["user"] is None
for attempt in range(5):
    request("login", 401, dict(credentials, password="wrong"), fresh, anonymous["csrf_token"])
request("login", 429, credentials, fresh, anonymous["csrf_token"])
print("PASS login, session rotation, CSRF, logout, and account throttling")

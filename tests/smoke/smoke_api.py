"""End-to-end smoke test of the API against a running server with the school list imported.

    python3 tests/smoke/smoke_api.py http://localhost:8080 <superadmin_mobile>

Exercises: login, me, masters CRUD down the hierarchy, accounts for every role, area limits,
forgot/reset password (needs alfa.otpDebug = true), reports. Creates rows with names starting
"ZZ Smoke" and removes what it can at the end.
"""
import json, sys, time, urllib.request, urllib.error

import random
RUN = str(random.randint(100000, 999999))  # unique names each run, so leftovers never clash
UD = "9" + RUN + "0000"
TMP = "S-ABCDEF" + RUN
MOB = "69" + RUN + "11"
BASE = sys.argv[1].rstrip("/") + "/api/v1"
SA = sys.argv[2]
PW = "alfafln"
fails = 0


def call(method, path, body=None, token=None, expect=None):
    global fails
    req = urllib.request.Request(BASE + path, method=method, data=json.dumps(body).encode() if body is not None else None)
    req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", "Bearer " + token)
    try:
        with urllib.request.urlopen(req) as r:
            code, out = r.status, json.loads(r.read() or b"{}")
    except urllib.error.HTTPError as e:
        code, out = e.code, json.loads(e.read() or b"{}")
    if expect is not None:
        ok = code == expect
        if not ok:
            fails += 1
        print(f"{'ok ' if ok else 'FAIL'} {method:6} {path:55} {code}" + ("" if ok else f"  expected {expect}: {out.get('error')}"))
    return code, out


def check(label, cond):
    global fails
    if not cond:
        fails += 1
    print(f"{'ok ' if cond else 'FAIL'} {label}")


def login(mobile, pw=PW, expect=200):
    _, o = call("POST", "/auth/login", {"mobile": mobile, "password": pw}, expect=expect)
    return (o.get("data") or {}).get("access_token")


sa = login(SA)
call("GET", "/me", token=sa, expect=200)
call("GET", "/me", expect=401)
login(SA, "wrong", expect=401)

# masters: walk down the hierarchy
_, st = call("GET", "/masters/states?q=Uttar", token=sa, expect=200)
up = st["data"][0]["id"]
_, d = call("POST", "/masters/districts", {"state_id": up, "name": "ZZ Smoke District " + RUN}, token=sa, expect=201)
did = d["data"]["id"]
call("POST", "/masters/districts", {"state_id": up, "name": "ZZ Smoke District " + RUN}, token=sa, expect=409)
_, b = call("POST", "/masters/blocks", {"district_id": did, "name": "ZZ Smoke Block " + RUN}, token=sa, expect=201)
bid = b["data"]["id"]
_, c = call("POST", "/masters/clusters", {"block_id": bid, "name": "ZZ Smoke Cluster " + RUN}, token=sa, expect=201)
cid = c["data"]["id"]
_, s = call("POST", "/masters/schools", {"cluster_id": cid, "name": "ZZ Smoke School " + RUN, "udise_code": UD}, token=sa, expect=201)
sid = s["data"]["id"]
assert s["data"]["district_id"] == did and s["data"]["state_id"] == up, "school chain not filled"
call("PUT", f"/masters/schools/{sid}", {"head_teacher": "Smoke HM"}, token=sa, expect=200)
call("POST", "/masters/schools", {"name": "No district"}, token=sa, expect=422)
call("GET", f"/masters/schools?cluster_id={cid}", token=sa, expect=200)
call("GET", "/lookups/blocks?parent_id=" + str(did), token=sa, expect=200)

# accounts for each role
mob = {"state_admin": "68" + RUN + "11", "district_admin": "68" + RUN + "12", "block_admin": "68" + RUN + "13", "cluster_admin": "68" + RUN + "14",
       "principal": "68" + RUN + "15", "teacher": "68" + RUN + "16", "student": "68" + RUN + "17"}
place = {"state_admin": {"state_id": up}, "district_admin": {"district_id": did}, "block_admin": {"block_id": bid},
         "cluster_admin": {"cluster_id": cid}, "principal": {"school_id": sid}, "teacher": {"school_id": sid}, "student": {"school_id": sid}}
ids = {}
for role, m in mob.items():
    _, u = call("POST", "/users", {"role": role, "name": f"ZZ Smoke {role}", "mobile": m, **place[role]}, token=sa, expect=201)
    ids[role] = u["data"]["id"]
call("POST", "/users", {"role": "teacher", "name": "dup", "mobile": mob["teacher"], "school_id": sid}, token=sa, expect=409)
call("POST", "/users", {"role": "district_admin", "name": "no place", "mobile": "9000000099"}, token=sa, expect=422)

tok = {r: login(m) for r, m in mob.items()}

# area limits
call("GET", "/masters/states", token=tok["district_admin"], expect=200)
_, ds = call("GET", "/masters/districts", token=tok["district_admin"], expect=200)
assert [x["id"] for x in ds["data"]] == [did], "district admin sees other districts"
call("POST", "/masters/districts", {"state_id": up, "name": "x"}, token=tok["state_admin"], expect=403)
_, other = call("GET", "/masters/schools?per_page=1&q=PAHADPUR", token=sa, expect=200)
call("POST", "/users", {"role": "teacher", "name": "outside", "mobile": "9000000098", "school_id": other["data"][0]["id"]}, token=tok["block_admin"], expect=403)
_, t2 = call("POST", "/users", {"role": "teacher", "name": "ZZ Smoke teacher 2", "mobile": "68" + RUN + "18", "school_id": sid}, token=tok["principal"], expect=201)
call("POST", "/users", {"role": "principal", "name": "nope", "mobile": "9000000097", "school_id": sid}, token=tok["teacher"], expect=403)
call("GET", "/users", token=tok["student"], expect=403)
call("GET", "/masters/schools", token=tok["teacher"], expect=403)
_, ul = call("GET", "/users", token=tok["cluster_admin"], expect=200)
assert all(u["school_id"] == sid or u["id"] == ids["cluster_admin"] for u in ul["data"]), "cluster admin sees outside users"

# reports
for r in ["superadmin", "state_admin", "district_admin", "block_admin", "cluster_admin", "principal"]:
    _, rep = call("GET", "/reports/overview", token=sa if r == "superadmin" else tok[r], expect=200)
    print(f"     {r:15} scope={rep['data']['scope']['level']}:{rep['data']['scope']['name']} rows={len(rep['data']['rows'])} schools={rep['data']['totals']['schools']}")
call("GET", "/reports/overview?level=district&id=1", token=tok["cluster_admin"], expect=403)
call("GET", "/reports/overview", token=tok["teacher"], expect=403)

# passwords
call("POST", "/me/password", {"current_password": PW, "password": "newpass1"}, token=tok["teacher"], expect=200)
login(mob["teacher"], PW, expect=401)
login(mob["teacher"], "newpass1", expect=200)
_, f = call("POST", "/auth/forgot-password", {"mobile": mob["teacher"]}, expect=200)
otp = f["data"].get("debug_otp")
if otp:
    call("POST", "/auth/reset-password", {"mobile": mob["teacher"], "otp": "000000" if otp != "000000" else "111111", "password": "x123456"}, expect=422)
    call("POST", "/auth/reset-password", {"mobile": mob["teacher"], "otp": otp, "password": "reset123"}, expect=200)
    login(mob["teacher"], "reset123", expect=200)
else:
    print("     (otpDebug off: reset flow not exercised)")
call("POST", f"/users/{ids['teacher']}/reset-password", {}, token=tok["principal"], expect=200)
login(mob["teacher"], PW, expect=200)
call("POST", "/auth/forgot-password", {"mobile": "9123456780"}, expect=200)  # unknown number answers the same

# refresh rotation
_, lo = call("POST", "/auth/login", {"mobile": mob["principal"], "password": PW}, expect=200)
rt = lo["data"]["refresh_token"]
call("POST", "/auth/refresh", {"refresh_token": rt}, expect=200)
call("POST", "/auth/refresh", {"refresh_token": rt}, expect=401)

# teaching content (v0.4.0): the engine's content from the database, editable by the super admin only
_, c = call("GET", "/content", token=tok["teacher"], expect=200)
check("content loaded", bool(c["data"].get("ins")) and len(c["data"]["games"]) == 20)
_, g = call("GET", "/content-admin/games?q=cnt", token=sa, expect=200)
gid = g["data"][0]["id"]; old = g["data"][0]["name_en"]
call("PUT", f"/content-admin/games/{gid}", {"name_hi": "गिनो", "name_en": "Count (smoke)"}, token=sa, expect=200)
_, c2 = call("GET", "/content", token=tok["teacher"], expect=200)
check("edited game name reaches the app", any(x["en"] == "Count (smoke)" for x in c2["data"]["games"]))
call("PUT", f"/content-admin/games/{gid}", {"name_hi": "गिनो", "name_en": old}, token=sa, expect=200)
call("PUT", f"/content-admin/games/{gid}", {"name_en": "x"}, token=tok["teacher"], expect=403)
call("POST", "/content-admin/books", {"title_hi": "x"}, token=sa, expect=405)
for res in ["books", "levels", "page-notes", "activities", "demo-lines", "quiz-sets", "quiz-questions", "house-parts", "lookfors", "lines"]:
    call("GET", f"/content-admin/{res}?per_page=1", token=sa, expect=200)

# learning events (v0.4.0): practice, quiz, lesson, send home → tables → reports
ev = [
    {"type": "practice", "uuid": "smoke-p-" + str(int(time.time())), "game": "cnt", "level": 1, "res": [1, 1, 0.5, 0, 1]},
    {"type": "quiz", "uuid": "smoke-q-" + str(int(time.time())), "set": "level", "book": "hin", "level": 0, "score": 6, "total": 8, "answers": [1, 0, 0, 0, 0, 0, 0, 0]},
    {"type": "lesson", "uuid": "smoke-l-" + str(int(time.time())), "book": "hin", "level": 0, "page": 6, "stage": 5, "done": 1},
    {"type": "send", "uuid": "smoke-s-" + str(int(time.time())), "book": "hin", "level": 0, "game": "hfs"},
    {"type": "nonsense"},
]
_, r = call("POST", "/me/events", {"events": ev}, token=tok["teacher"], expect=200)
check("4 events recorded, 1 skipped", r["data"] == {"recorded": 4, "skipped": 1})
_, r2 = call("POST", "/me/events", {"events": ev[:1]}, token=tok["teacher"], expect=200)  # same uuid: no second row
_, ov = call("GET", "/reports/overview", token=tok["principal"], expect=200)
check("report counts the lesson, send, practice, quiz", all(ov["data"]["totals"][k] >= 1 for k in ("lessons_taught", "home_sends", "practice_sessions", "quizzes_passed")))
_, lr = call("GET", "/reports/learning", token=tok["principal"], expect=200)
check("learning report per subject", len(lr["data"]["subjects"]) == 3 and lr["data"]["children"] is not None)
call("GET", "/reports/learning", token=tok["teacher"], expect=403)
call("PUT", "/me/app-state", {"set": {"alfa26_lv": json.dumps({"hin": {"t": [True], "s": [True], "q": [False]}})}}, token=tok["teacher"], expect=200)
_, ov2 = call("GET", "/reports/overview", token=tok["principal"], expect=200)
check("a level taught and sent home is a star", ov2["data"]["totals"]["stars"] >= 1)

# school list import from the admin (v0.4.8)
_, im = call("POST", "/masters/schools/import", {"rows": [{"state": "ZZ Smoke State " + RUN, "district": "ZZ Smoke District " + RUN, "block": "ZZ Smoke Block " + RUN, "cluster": "", "school_name": "ZZ Smoke Imported School", "udise_code": ""}]}, token=sa, expect=200)
check("import adds state, district, block and school", im["data"]["schools_new"] + im["data"]["schools_updated"] == 1)
call("POST", "/masters/schools/import", {"rows": [{"state": "x"}]}, token=sa, expect=422)
call("POST", "/masters/schools/import", {"rows": []}, token=tok["teacher"], expect=403)

# temporary school code + teacher import + switch on together (v0.4.12)
_, im = call("POST", "/masters/schools/import", {"rows": [{"state": "ZZ Smoke State " + RUN, "district": "ZZ Smoke District " + RUN, "block": "ZZ Smoke Block " + RUN, "cluster": "", "school_name": "ZZ Smoke Temp School " + RUN, "udise_code": TMP}]}, token=sa, expect=200)
check("school with a temporary code is kept", im["data"]["schools_new"] + im["data"]["schools_updated"] == 1)
_, ti = call("POST", "/users/import", {"rows": [{"name": "ZZ Smoke Imported", "mobile": MOB, "school_code": TMP}, {"name": "bad", "mobile": "12", "school_code": "x"}, {"name": "nowhere", "mobile": "6999000112", "school_code": "S-000000000000"}]}, token=sa, expect=200)
check("teacher import: created or existing, bad row, unknown school", ti["data"]["created"] + ti["data"]["existing"] == 1 and ti["data"]["invalid"] == 1 and ti["data"]["no_school"] == 1)
call("POST", "/users/import", {"rows": []}, token=tok["teacher"], expect=403)
_, lg = call("POST", "/auth/login", {"mobile": MOB, "password": "alfafln"}, expect=None)
check("imported teacher starts switched off (or was removed)", lg.get("error") is not None)
call("POST", "/users/bulk-status", {"status": "active"}, token=sa, expect=422)
_, found = call("GET", "/users?q=" + MOB, token=sa, expect=200)
if found["data"]:
    imp = found["data"][0]
    _, bs = call("POST", "/users/bulk-status", {"status": "active", "school_id": imp["school_id"]}, token=sa, expect=200)
    check("switch on by school", bs["data"]["changed"] >= 1)
    call("DELETE", f"/users/{imp['id']}", token=sa, expect=200)

# clean up
for uid in list(ids.values()) + [t2["data"]["id"]]:
    call("DELETE", f"/users/{uid}", token=sa, expect=200)
call("DELETE", f"/masters/districts/{did}?hard=1", token=sa, expect=409)  # still used by the school
call("DELETE", f"/masters/schools/{sid}", token=sa, expect=200)           # deactivates

print("\nALL PASSED" if not fails else f"\n{fails} FAILED")
sys.exit(1 if fails else 0)

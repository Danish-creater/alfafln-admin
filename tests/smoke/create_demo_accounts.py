"""Create one demo login per role (staging only).  python3 tests/smoke/create_demo_accounts.py http://localhost:8080 <superadmin_mobile>
All use the default password. Places: Madhya Pradesh › Vidisha › Sironj › first cluster with schools."""
import json, sys, urllib.request

B = sys.argv[1].rstrip("/") + "/api/v1"


def call(m, p, body=None, tok=None):
    r = urllib.request.Request(B + p, method=m, data=json.dumps(body).encode() if body is not None else None, headers={"Content-Type": "application/json"})
    if tok:
        r.add_header("Authorization", "Bearer " + tok)
    try:
        with urllib.request.urlopen(r) as x:
            return json.loads(x.read())
    except urllib.error.HTTPError as e:
        return json.loads(e.read())


tok = call("POST", "/auth/login", {"mobile": sys.argv[2], "password": "alfafln"})["data"]["access_token"]
state = call("GET", "/lookups/states?q=Madhya", tok=tok)["data"][0]["id"]
dist = call("GET", f"/lookups/districts?parent_id={state}&q=Vidisha", tok=tok)["data"][0]["id"]
block = call("GET", f"/lookups/blocks?parent_id={dist}&q=Sironj", tok=tok)["data"][0]["id"]
cluster = call("GET", f"/masters/clusters?block_id={block}&per_page=100", tok=tok)["data"]
cluster = max(cluster, key=lambda c: c["schools_count"])["id"]
school = call("GET", f"/lookups/schools?cluster_id={cluster}", tok=tok)["data"][0]["id"]
demo = [("state_admin", "9100000001", "Demo State Officer", {"state_id": state}),
        ("district_admin", "9100000002", "Demo District Officer", {"district_id": dist}),
        ("block_admin", "9100000003", "Demo Block Officer", {"block_id": block}),
        ("cluster_admin", "9100000004", "Demo Cluster Officer", {"cluster_id": cluster}),
        ("principal", "9100000005", "Demo Principal", {"school_id": school}),
        ("teacher", "9100000006", "Sunita Sharma", {"school_id": school}),
        ("student", "9100000007", "Demo Family", {"school_id": school})]
for role, mob, name, place in demo:
    r = call("POST", "/users", {"role": role, "mobile": mob, "name": name, **place}, tok)
    print(role.ljust(15), mob, "ok" if r.get("data") else r.get("error", {}).get("message"))

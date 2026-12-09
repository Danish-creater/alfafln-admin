"""Extract content and binary assets from the ALfA 3.4 single-file prototype.

Usage: python3 -I extract_prototype.py <prototype.html> <school_list.xlsx> <out_dir>

Writes:
  out/assets/{pages,img,audio}/...   binary files (to upload to S3)
  out/content/*.json                 seedable content (books, levels, notes, house, games, quizzes, lines)
  out/content/schools.csv            27k implementation schools from the xlsx
  out/manifest.json                  inventory with counts and sizes
"""
import base64, csv, json, os, re, sys

src, xlsx, out = sys.argv[1], sys.argv[2], sys.argv[3]
lines = open(src, encoding="utf-8").read().split("\n")


def const(name):
    for ln in lines:
        if ln.startswith(f"const {name}="):
            return json.loads(ln[len(f"const {name}="):].rstrip().rstrip(";"))
    raise KeyError(name)


A = const("ASSETS")
EXT = {"image/webp": "webp", "image/png": "png", "image/jpeg": "jpg", "audio/mpeg": "mp3",
       "audio/mp3": "mp3", "audio/ogg": "ogg", "audio/webm": "webm", "audio/aac": "aac", "image/svg+xml": "svg"}
manifest = {"assets": {}, "content": {}}


def save_data_uri(folder, key, uri):
    m = re.match(r"data:([^;]+);base64,(.*)", uri, re.S)
    if not m:
        return None
    mime, b64 = m.groups()
    safe = re.sub(r"[^\w\-]", lambda c: "u%04x" % ord(c.group()), key)
    path = os.path.join(out, "assets", folder, f"{safe}.{EXT.get(mime, 'bin')}")
    os.makedirs(os.path.dirname(path), exist_ok=True)
    data = base64.b64decode(b64)
    open(path, "wb").write(data)
    return {"key": key, "file": os.path.relpath(path, out), "mime": mime, "bytes": len(data)}


for group, folder in [("pages", "pages"), ("img", "img"), ("aud", "audio")]:
    items = [save_data_uri(folder, k, v) for k, v in A[group].items()]
    items = [i for i in items if i]
    manifest["assets"][folder] = {"count": len(items), "bytes": sum(i["bytes"] for i in items), "items": items}

os.makedirs(os.path.join(out, "content"), exist_ok=True)


def dump(name, obj):
    p = os.path.join(out, "content", name + ".json")
    json.dump(obj, open(p, "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    manifest["content"][name] = os.path.getsize(p)


dump("books_instructions", A["ins"])          # levels -> pages -> notes; levels.more = class/home activities
dump("book_page_counts", A["npg"])
dump("page_hotspots", A["qr"])                 # QR/link hotspots per page with normalised boxes
dump("alfa_house", A["house"])                 # roof, 5 pillars, floor, goals
dump("demo_scripts", A["ex"])                  # 4-line teacher/child demo per level
dump("ui_lines", A["lines"])                   # praise, try-again, welcome quotes, tour lines
dump("galvaniser_quiz", const("GP"))           # 8 quiz sets (roof, pillars, floor) with scaffolds

# static tables that live in the JS
js = "\n".join(lines)
dump("upd_school_tree", const("UPD"))         # district -> block -> [school, udise, children]

# schools from the xlsx
import openpyxl
wb = openpyxl.load_workbook(xlsx, read_only=True)
ws = wb["Implementation schools"]
cols = ["s_no", "geography", "programme", "state", "district", "block", "cluster", "school_name",
        "udise_code", "school_type", "head_teacher", "teachers", "students_gr1_5", "note"]
p = os.path.join(out, "content", "schools.csv")
n = 0
with open(p, "w", newline="", encoding="utf-8") as f:
    w = csv.writer(f)
    w.writerow(cols)
    for r in ws.iter_rows(min_row=5, values_only=True):
        if r[0] is None:
            continue
        w.writerow(["" if v is None else str(v).strip() for v in r[:14]])
        n += 1
manifest["content"]["schools.csv"] = {"rows": n}

json.dump(manifest, open(os.path.join(out, "manifest.json"), "w"), indent=1)
print(json.dumps({k: {kk: (vv["count"], round(vv["bytes"] / 1e6, 1)) for kk, vv in v.items()} if k == "assets" else v
                  for k, v in manifest.items()}, indent=1))

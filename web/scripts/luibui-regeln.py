"""Übernimmt die Textregeln von luibui (rules/b-muster/*.yaml) für den Skill-Schnelltest.

Aufruf (mit der Python-Umgebung von luibui, die PyYAML hat):
  ~/Code/luibui/.venv/bin/python scripts/luibui-regeln.py ~/Code/luibui > src/lib/skill-check/luibui-regeln.ts

Python-Inline-Flags wie (?i) werden zu JavaScript-Flags; die Testfälle kommen mit und laufen in
skill-check.test.ts gegen die übersetzten Muster.
"""

import json
import re
import subprocess
import sys
from pathlib import Path

import yaml

root = Path(sys.argv[1]).expanduser()
commit = subprocess.run(
    ["git", "-C", str(root), "log", "-1", "--format=%h", "--", "rules/b-muster"],
    capture_output=True, text=True, check=True,
).stdout.strip()

W = r"\p{L}\p{N}\p{M}_"
WB = f"(?:(?<=[{W}])(?![{W}])|(?<![{W}])(?=[{W}]))"


def to_js(src: str) -> str:
    """Python-`regex` behandelt \\b, \\w und \\W Unicode-fähig, JavaScript nur ASCII.
    Darum werden sie ausgeschrieben – sonst greift z. B. \\b vor „Überspringe“ nicht."""
    out, i, in_class = [], 0, False
    while i < len(src):
        c = src[i]
        if c == "\\" and i + 1 < len(src):
            n = src[i + 1]
            if n == "b" and not in_class:
                out.append(WB)
            elif n == "w":
                out.append(W if in_class else f"[{W}]")
            elif n == "W" and not in_class:
                out.append(f"[^{W}]")
            else:
                out.append(c + n)
            i += 2
            continue
        if c == "[" and not in_class:
            in_class = True
        elif c == "]" and in_class:
            in_class = False
        out.append(c)
        i += 1
    return "".join(out)


rules = []
for path in sorted((root / "rules" / "b-muster").glob("*.yaml")):
    d = yaml.safe_load(path.read_text("utf-8"))
    muster = []
    for p in d["muster"]:
        m = re.match(r"^\(\?([a-z]+)\)", p)
        flags = set(m.group(1)) if m else set()
        source = p[m.end():] if m else p
        js = "u" + ("i" if "i" in flags else "") + ("m" if "m" in flags else "")
        muster.append({"source": to_js(source), "flags": js})
    tests = d.get("tests", {})
    rules.append({
        "id": d["id"],
        "katalog": d["katalog"],
        "schwere": d["schwere"],
        "titel": d["titel"],
        "erklaerung": " ".join(str(d["erklaerung"]).split()),
        "fix": " ".join(str(d["fix"]).split()),
        "muster": muster,
        "treffer": tests.get("treffer", []),
        "keinTreffer": tests.get("kein_treffer", []),
    })

print("// Automatisch erzeugt aus luibui rules/b-muster – nicht von Hand ändern.")
print("// Neu erzeugen: siehe scripts/luibui-regeln.py")
print()
print('import type { TextRegel } from "./types";')
print()
print(f'export const LUIBUI_STAND = "{commit}";')
print()
print("export const LUIBUI_REGELN: TextRegel[] = " + json.dumps(rules, ensure_ascii=False, indent=2) + ";")

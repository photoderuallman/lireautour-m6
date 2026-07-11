#!/usr/bin/env python3
"""Build static local C-page folders from data/store.json.

The production app renders C pages dynamically through public.php and hostnames.
This script creates a Mac-friendly static mirror under local/:

  local/
    index.html
    c1/index.html
    ...
    cN/<pitch-slug>/index.html
"""

from __future__ import annotations

import html
import json
import shutil
from pathlib import Path
from typing import Any


ROOT = Path(__file__).resolve().parents[1]
STORE_PATH = ROOT / "data" / "store.json"
LOCAL_DIR = ROOT / "local"
C_IDS = [f"c{i}" for i in range(1, 6)]


def read_store() -> dict[str, Any]:
    if not STORE_PATH.exists():
        return {"shots": [], "clients": [], "cProfiles": [], "pitches": []}
    with STORE_PATH.open("r", encoding="utf-8") as handle:
        data = json.load(handle)
    return {
        "shots": list(data.get("shots") or []),
        "clients": list(data.get("clients") or []),
        "cProfiles": list(data.get("cProfiles") or []),
        "pitches": list(data.get("pitches") or []),
    }


def esc(value: Any) -> str:
    return html.escape(str(value or ""), quote=True)


def lower(value: Any) -> str:
    return str(value or "").lower()


def rel_asset(url: Any, depth: int) -> str:
    value = str(url or "")
    if value.startswith(("http://", "https://", "data:")):
        return value
    if value.startswith("./"):
        value = value[2:]
    value = value.lstrip("/")
    return "../" * depth + value


def client_line(featured_client_ids: list[str], shot_ids: list[str], shot_map: dict[str, dict[str, Any]], client_map: dict[str, dict[str, Any]]) -> str:
    available: dict[str, dict[str, Any]] = {}
    for shot_id in shot_ids:
        shot = shot_map.get(str(shot_id))
        if not shot:
            continue
        client_id = str(shot.get("clientId") or "")
        if client_id and client_id in client_map and client_id not in available:
            available[client_id] = client_map[client_id]

    names: list[str] = []
    for client_id in featured_client_ids:
        client = available.get(str(client_id))
        if client and len(names) < 5:
            names.append(lower(client.get("name")))

    if not names:
        return ""
    return "compiled from essentials for " + ", ".join(names) + ", etc."


def page_css(depth: int) -> str:
    semi = rel_asset("AeonikTRIAL-SemiBold.otf", depth)
    medium = rel_asset("AeonikTRIAL-Medium.otf", depth)
    return f"""
      @font-face {{
        font-family: "Lire Aeonik Semi";
        src: url("{esc(semi)}") format("opentype");
        font-weight: 600;
        font-style: normal;
        font-display: swap;
      }}

      @font-face {{
        font-family: "Lire Aeonik Medium";
        src: url("{esc(medium)}") format("opentype");
        font-weight: 500;
        font-style: normal;
        font-display: swap;
      }}

      :root {{
        --text: #000;
        --muted: #747474;
        --x: clamp(16px, 3.8vw, 44px);
        --image-width: 100%;
        --separator-gap: clamp(174px, 24vw, 264px);
        --caption-space: 28px;
      }}

      * {{ box-sizing: border-box; }}

      html,
      body {{
        min-height: 100%;
        margin: 0;
        background: #fff;
        color: var(--text);
        font-family: "Lire Aeonik Medium", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        letter-spacing: 0;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
      }}

      a {{
        color: currentColor;
        text-decoration: none;
      }}

      a:focus-visible {{
        outline: 2px solid currentColor;
        outline-offset: 6px;
      }}

      .topline {{
        min-height: clamp(314px, 37vw, 472px);
        padding: max(26px, env(safe-area-inset-top)) var(--x) 42px;
      }}

      .mark {{
        display: inline-block;
        font-family: "Lire Aeonik Semi", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        font-size: clamp(84px, 23vw, 148px);
        font-weight: 600;
        line-height: 0.78;
      }}

      .description {{
        max-width: min(520px, calc(100vw - var(--x) * 2));
        margin-top: 15px;
        font-size: clamp(16px, 4.05vw, 23px);
        font-weight: 500;
        line-height: 1.05;
      }}

      .description-line + .description-line {{ margin-top: 0.36em; }}

      .stream {{
        display: block;
        padding-bottom: max(18px, env(safe-area-inset-bottom));
      }}

      .shot-card {{
        --current-caption-space: 0px;
        width: var(--image-width);
        margin: 0 auto var(--separator-gap);
      }}

      .shot-card.has-caption {{
        --current-caption-space: var(--caption-space);
        margin-bottom: calc(var(--separator-gap) - var(--caption-space));
      }}

      .shot-card img {{
        display: block;
        width: 100%;
        height: auto;
      }}

      .client-caption {{
        min-height: var(--caption-space);
        padding-top: 6px;
        color: var(--text);
        font-size: 16px;
        font-weight: 500;
        line-height: 1;
        text-align: center;
        text-transform: lowercase;
      }}

      .separator {{
        margin: 0 auto var(--separator-gap);
        color: var(--text);
        font-family: "Lire Aeonik Semi", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        font-size: clamp(16px, 3.8vw, 24px);
        font-weight: 600;
        line-height: 1.02;
        text-align: center;
      }}

      .separator span {{ display: block; }}

      .disabled,
      .empty {{
        min-height: 50vh;
        display: grid;
        place-items: center;
        padding: 24px;
        color: var(--muted);
        font-size: 14px;
        text-align: center;
      }}

      @media (min-width: 760px) {{
        :root {{ --image-width: 90%; }}
      }}
    """


def render_public_page(
    *,
    c_id: str,
    description: str,
    featured_client_ids: list[str],
    shot_ids: list[str],
    shot_map: dict[str, dict[str, Any]],
    client_map: dict[str, dict[str, Any]],
    disabled: bool,
    noindex: bool,
    depth: int,
) -> str:
    title = f"LIREAUTOUR {c_id.upper()}"
    line = client_line(featured_client_ids, shot_ids, shot_map, client_map)
    shots = [shot_map[str(shot_id)] for shot_id in shot_ids if str(shot_id) in shot_map]

    body = ""
    if disabled:
        body = '<main class="disabled">Page is currently disabled.</main>'
    elif not shots:
        body = '<main class="empty">No essentials assigned yet.</main>'
    else:
        cards: list[str] = []
        for index, shot in enumerate(shots):
            client_id = str(shot.get("clientId") or "")
            client_name = ""
            if client_id in client_map:
                client_name = str(client_map[client_id].get("name") or "")
            elif shot.get("clientName"):
                client_name = str(shot.get("clientName") or "")
            has_caption = bool(client_name.strip())
            caption = f'<div class="client-caption">{esc(lower(client_name))}</div>' if has_caption else ""
            cards.append(
                f"""<article class="shot-card{' has-caption' if has_caption else ''}">
          <img src="{esc(rel_asset(shot.get('imageUrl'), depth))}" alt="" loading="lazy" decoding="async" />
          {caption}
        </article>"""
            )
            if index < len(shots) - 1:
                cards.append(
                    """<div class="separator" aria-label="LIREAUTOURDUMONDE commercial photography project">
          <span>LIREAUTOURDUMONDE</span>
          <span>commercial photography project</span>
        </div>"""
                )
        body = '<main class="stream" aria-label="' + esc(title) + '">\n        ' + "\n        ".join(cards) + "\n      </main>"

    robots = '<meta name="robots" content="noindex, nofollow" />' if noindex else ""
    description_html = ""
    if description.strip() or line:
        description_html = '<div class="description">'
        if description.strip():
            description_html += f'<div class="description-line">{esc(description)}</div>'
        if line:
            description_html += f'<div class="description-line">{esc(line)}</div>'
        description_html += "</div>"

    return f"""<!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#ffffff" />
    {robots}
    <title>{esc(title)}</title>
    <style>{page_css(depth)}
    </style>
  </head>
  <body>
    <header class="topline">
      <a class="mark" href="{esc('../' * depth or './')}" aria-label="LIREAUTOUR local root">{esc(c_id.upper())}</a>
      {description_html}
    </header>
    {body}
  </body>
</html>
"""


def render_local_index(c_profiles: list[dict[str, Any]]) -> str:
    items = []
    profile_map = {str(profile.get("id") or ""): profile for profile in c_profiles}
    for c_id in C_IDS:
        profile = profile_map.get(c_id, {})
        state = "published" if profile.get("published") else "disabled"
        description = str(profile.get("description") or "")
        items.append(
            f"""<a class="c-link" href="./{esc(c_id)}/">
        <span>{esc(c_id.upper())}</span>
        <small>{esc(state)}{(' / ' + esc(description)) if description else ''}</small>
      </a>"""
        )

    return f"""<!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>LIREAUTOURDUMONDE local Cs</title>
    <style>
      @font-face {{
        font-family: "Lire Aeonik";
        src: url("../AeonikTRIAL-SemiBold.otf") format("opentype");
        font-weight: 600;
        font-style: normal;
        font-display: swap;
      }}
      * {{ box-sizing: border-box; }}
      body {{
        margin: 0;
        min-height: 100vh;
        padding: clamp(18px, 4vw, 44px);
        font-family: "Lire Aeonik", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        background: #fff;
        color: #000;
      }}
      h1 {{
        margin: 0 0 32px;
        font-size: clamp(42px, 11vw, 112px);
        line-height: 0.86;
      }}
      .grid {{
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 1px;
        border: 1px solid #000;
      }}
      .c-link {{
        min-height: 160px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 16px;
        color: currentColor;
        text-decoration: none;
        border: 1px solid #000;
        margin: -1px 0 0 -1px;
      }}
      .c-link span {{
        font-size: clamp(48px, 9vw, 86px);
        line-height: 0.82;
      }}
      .c-link small {{
        max-width: 26ch;
        color: #747474;
        font-size: 14px;
        line-height: 1.1;
      }}
    </style>
  </head>
  <body>
    <h1>LIREAUTOURDUMONDE<br />LOCAL CS</h1>
    <main class="grid">
      {"".join(items)}
    </main>
  </body>
</html>
"""


def write_file(path: Path, content: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(content, encoding="utf-8")


def main() -> None:
    data = read_store()
    shot_map = {str(shot.get("id") or ""): shot for shot in data["shots"] if shot.get("id")}
    client_map = {str(client.get("id") or ""): client for client in data["clients"] if client.get("id")}
    profile_map = {str(profile.get("id") or ""): profile for profile in data["cProfiles"]}

    write_file(LOCAL_DIR / "index.html", render_local_index(data["cProfiles"]))

    if LOCAL_DIR.exists():
        for child in LOCAL_DIR.iterdir():
            if child.is_dir() and child.name.startswith("c") and child.name not in C_IDS:
                shutil.rmtree(child)

    for c_id in C_IDS:
        profile = profile_map.get(c_id, {"id": c_id, "published": False, "description": "", "featuredClientIds": [], "shotIds": []})
        write_file(
            LOCAL_DIR / c_id / "index.html",
            render_public_page(
                c_id=c_id,
                description=str(profile.get("description") or ""),
                featured_client_ids=list(profile.get("featuredClientIds") or []),
                shot_ids=list(profile.get("shotIds") or []),
                shot_map=shot_map,
                client_map=client_map,
                disabled=not bool(profile.get("published")),
                noindex=not bool(profile.get("published")),
                depth=2,
            ),
        )

    for pitch in data["pitches"]:
        c_id = str(pitch.get("parentC") or "")
        slug = str(pitch.get("slug") or "").strip("/")
        if c_id not in C_IDS or not slug:
            continue
        write_file(
            LOCAL_DIR / c_id / slug / "index.html",
            render_public_page(
                c_id=c_id,
                description=str(pitch.get("description") or ""),
                featured_client_ids=list(pitch.get("featuredClientIds") or []),
                shot_ids=list(pitch.get("shotIds") or []),
                shot_map=shot_map,
                client_map=client_map,
                disabled=not bool(pitch.get("published")),
                noindex=True,
                depth=3,
            ),
        )

    print(f"Built local C pages in {LOCAL_DIR}")


if __name__ == "__main__":
    main()

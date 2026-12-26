#!/usr/bin/env python3
"""Builds the GitHub wiki from handbuch/*.md and optionally pushes it to <repo>.wiki.git.

The wiki is never edited by hand: every page is a file in handbuch/, and the file name is the
page name. To add, change or remove a wiki page, add, change or delete the file. The script
- copies each page and turns links such as ``Installation.md#anchor`` into wiki links and links to
  files of the repository (``../LICENSE``) into full addresses; a link to an unknown page or
  heading stops the build,
- creates ``_Sidebar.md`` (groups and order as in ``Home.md``) and ``_Footer.md``,
- with ``--push`` mirrors the result into the wiki (pages without a file are removed there).

Usage:
    python3 scripts/build-wiki.py            # write to build/wiki (also checks all links)
    python3 scripts/build-wiki.py --push     # build and push to the wiki
"""

from __future__ import annotations

import argparse
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SOURCE = ROOT / "handbuch"
DEFAULT_OUTPUT = ROOT / "build" / "wiki"
REPO = "https://github.com/roberteinsle/openwehr"
FORUM = "https://www.openwehr.de/forum"

# Neutral identity for wiki commits: no personal data in the wiki history.
COMMIT_NAME = "github-actions[bot]"
COMMIT_EMAIL = "41898282+github-actions[bot]@users.noreply.github.com"

# [Text](Page.md), [Text](Page.md#anchor) and [Text](#anchor); page names contain umlauts
PAGE_LINK = re.compile(r"\]\((?:(?P<page>[\w-]+)\.md)?(?P<anchor>#[^)\s]+)?\)")
REPO_LINK = re.compile(r"\]\(\.\./(?P<path>[^)\s]+)\)")
HEADING = re.compile(r"^(#{1,6})\s+(.+?)\s*$")


def headings(text: str) -> list[tuple[int, str]]:
    """Level and text of every heading, leaving out comments in code blocks."""
    found, in_code = [], False
    for line in text.splitlines():
        if line.lstrip().startswith("```"):
            in_code = not in_code
        elif not in_code and (match := HEADING.match(line)):
            found.append((len(match.group(1)), match.group(2)))
    return found


def anchors(text: str) -> set[str]:
    """The anchors GitHub gives the headings (repeated ones get -1, -2 …)."""
    result: set[str] = set()
    count: dict[str, int] = {}
    for _, title in headings(text):
        slug = re.sub(r"[^\w\- ]", "", title.lower()).replace(" ", "-")
        number = count.get(slug, 0)
        count[slug] = number + 1
        result.add(f"{slug}-{number}" if number else slug)
    return result


def page_title(name: str, text: str) -> str:
    """The first heading of the page, otherwise the file name."""
    return next((title for level, title in headings(text) if level == 1), name.replace("-", " "))


def convert_links(name: str, pages: dict[str, str], targets: dict[str, set[str]]) -> str:
    def page_link(match: re.Match[str]) -> str:
        page, anchor = match.group("page"), match.group("anchor") or ""
        if page is None and not anchor:
            return match.group(0)
        if page is not None and page not in pages:
            raise SystemExit(f"handbuch/{name}.md: link to unknown page {page}.md")
        if anchor and anchor[1:] not in targets[page or name]:
            raise SystemExit(f"handbuch/{name}.md: link to unknown heading {page or name}.md{anchor}")
        return f"]({page or ''}{anchor})"

    def repo_link(match: re.Match[str]) -> str:
        path = match.group("path")
        if not (ROOT / path.split("#")[0]).exists():
            raise SystemExit(f"handbuch/{name}.md: link to unknown file {path}")
        return f"]({REPO}/blob/main/{path})"

    return REPO_LINK.sub(repo_link, PAGE_LINK.sub(page_link, pages[name]))


def sidebar(pages: dict[str, str]) -> str:
    """The pages in the groups (## headings) and order of their first link in Home.md, the rest at the end."""
    lines = ["**[Startseite](Home)**", "", f"💬 **[Forum]({FORUM})** – Fragen & Ideen"]
    seen = {"Home"}

    def entries(names: list[str]) -> list[str]:
        new = [name for name in dict.fromkeys(names) if name in pages and name not in seen]
        seen.update(new)
        return [f"- [{page_title(name, pages[name])}]({name})" for name in new]

    # Text before the first group is an introduction, not a list of pages
    for section in re.split(r"^## ", pages["Home"], flags=re.MULTILINE)[1:]:
        title, _, body = section.partition("\n")
        # Only the first link of a list item or table row names a page of the group
        names = re.findall(r"^(?:- |\| )\[[^\]]+\]\(([\w-]+)\.md\)", body, flags=re.MULTILINE)
        if group := entries(names):
            lines += ["", f"**{title.strip()}**", *group]
    if rest := entries(sorted(pages)):
        lines += ["", "**Weitere Seiten**", *rest]
    return "\n".join(lines) + "\n"


def version() -> str:
    match = re.search(r"'version' => '(V\.\d+(?:\.\d+){1,3})'", (ROOT / "config" / "app.php").read_text(encoding="utf-8"))
    if not match:
        raise SystemExit("No version found in config/app.php")
    return match.group(1)


def footer() -> str:
    return (
        f"openwehr {version()} · freie Software unter der [AGPL-3.0]({REPO}/blob/main/LICENSE) · "
        f"[www.openwehr.de](https://www.openwehr.de) · Fragen und Ideen: [Forum]({FORUM}) · Fehler: [Issues]({REPO}/issues)\n\n"
        f"Erzeugt aus [`handbuch/`]({REPO}/tree/main/handbuch), Änderungen bitte nur dort.\n"
    )


def build(output: Path) -> int:
    pages = {path.stem: path.read_text(encoding="utf-8") for path in sorted(SOURCE.glob("*.md"))}
    if "Home" not in pages:
        raise SystemExit("handbuch/Home.md is missing (start page of the wiki)")
    targets = {name: anchors(text) for name, text in pages.items()}
    files = {name: convert_links(name, pages, targets) for name in pages}
    files |= {"_Sidebar": sidebar(pages), "_Footer": footer()}

    if output.exists():
        shutil.rmtree(output)
    output.mkdir(parents=True)
    for name, text in files.items():
        (output / f"{name}.md").write_text(text, encoding="utf-8")
    return len(pages)


def git(*args: str, cwd: Path) -> str:
    return subprocess.run(["git", *args], cwd=cwd, check=True, capture_output=True, text=True).stdout.strip()


def push(output: Path) -> None:
    remote = re.sub(r"(\.git)?/?$", ".wiki.git", git("remote", "get-url", "origin", cwd=ROOT), count=1)
    revision = git("rev-parse", "--short", "HEAD", cwd=ROOT)

    with tempfile.TemporaryDirectory(prefix="openwehr-wiki-") as directory:
        clone = Path(directory) / "wiki"
        try:
            git("clone", "--quiet", "--depth", "1", remote, str(clone), cwd=ROOT)
        except subprocess.CalledProcessError as error:
            raise SystemExit(f"Could not clone {remote}: {error.stderr.strip()}") from error

        for existing in clone.glob("*.md"):
            existing.unlink()
        for page in output.glob("*.md"):
            shutil.copy2(page, clone / page.name)

        git("add", "--all", cwd=clone)
        if not git("status", "--porcelain", cwd=clone):
            print("Wiki is up to date.")
            return

        git("-c", f"user.name={COMMIT_NAME}", "-c", f"user.email={COMMIT_EMAIL}",
            "commit", "--quiet", "-m", f"Update wiki from handbuch/ ({version()}, {revision})", cwd=clone)
        try:
            git("push", "--quiet", "origin", "HEAD", cwd=clone)
        except subprocess.CalledProcessError as error:
            raise SystemExit(f"Could not push to {remote}: {error.stderr.strip()}") from error
        print("Wiki pushed.")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT, help="target directory, emptied first (default: build/wiki)")
    parser.add_argument("--push", action="store_true", help="push the result to the wiki repository")
    arguments = parser.parse_args()

    print(f"{build(arguments.output)} pages written to {arguments.output}")
    if arguments.push:
        push(arguments.output)


if __name__ == "__main__":
    sys.exit(main())

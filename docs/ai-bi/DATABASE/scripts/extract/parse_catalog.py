#!/usr/bin/env python3
"""
parse_catalog.py — split a psql 'aligned' inspection dump into sections + rows.

Usage:  python3 -I parse_catalog.py <catalog.txt> <out.json>

psql aligned format (border style 1):
     col_a  | col_b
    --------+------
     v1     | v2
    (2 rows)

A data row starts on a line that has '|' at EVERY separator position of the
separator line; following lines that do not are continuation text (embedded
newlines inside a cell) and are appended to the last cell of the current row.
Sections start with '=== <id>. <title> ==='. The function-definition section
(14b) has multi-thousand-line cells and is summarised, not fully materialised.
Pure stdlib; reads untrusted text only (no eval/exec).
"""
import json
import re
import sys

SECTION_RE = re.compile(r"^=== (\d+[a-z]?)\. (.+?) ===\s*$")
FOOTER_RE = re.compile(r"^\((\d+) rows?\)\s*$")


def split_sections(lines):
    sections = []
    cur = None
    for i, line in enumerate(lines):
        m = SECTION_RE.match(line)
        if m:
            cur = {"id": m.group(1), "title": m.group(2), "start_line": i + 1, "lines": []}
            sections.append(cur)
        elif cur is not None:
            cur["lines"].append(line.rstrip("\n"))
    return sections


def parse_tables(lines, max_cell_lines=None):
    """Return list of tables: {columns, rows, n_rows_declared}. rows = list of list[str]."""
    tables = []
    i = 0
    n = len(lines)
    while i < n:
        line = lines[i]
        # separator line: ---+---+---
        if re.match(r"^-+(\+-+)+\s*$", line) and i > 0:
            header = lines[i - 1]
            sep_positions = [k for k, ch in enumerate(line) if ch == "+"]
            # cells of the header
            cols = split_cells(header, sep_positions)
            cols = [c.strip() for c in cols]
            table = {"columns": cols, "rows": [], "declared": None, "header_line": i}
            i += 1
            cur = None
            cont = 0
            while i < n:
                ln = lines[i]
                fm = FOOTER_RE.match(ln)
                if fm:
                    table["declared"] = int(fm.group(1))
                    i += 1
                    break
                if SECTION_RE.match(ln):
                    break
                if is_row_start(ln, sep_positions):
                    cells = [c.strip() for c in split_cells(ln, sep_positions)]
                    if cells and cells[0] == "" and cur is not None and not all(c == "" for c in cells):
                        # continuation line of a multi-line cell: psql draws the borders,
                        # single-line columns are blank — merge into the current row
                        if max_cell_lines is None or cont < max_cell_lines:
                            for k, c in enumerate(cells):
                                if c and k < len(cur):
                                    cur[k] = (cur[k] + "\n" + c).strip() if cur[k] else c
                        cont += 1
                    else:
                        cur = cells
                        table["rows"].append(cur)
                        cont = 0
                elif cur is not None:
                    # unbordered continuation (should not happen in aligned output) — bounded
                    if max_cell_lines is None or cont < max_cell_lines:
                        cur[-1] = (cur[-1] + "\n" + ln).strip() if cur[-1] else ln.strip()
                    cont += 1
                i += 1
            tables.append(table)
        else:
            i += 1
    return tables


def split_cells(line, sep_positions):
    # the row starts with a space then the first cell; separators at sep_positions
    bounds = [-1] + sep_positions + [None]
    cells = []
    for a, b in zip(bounds[:-1], bounds[1:]):
        s = a + 1
        e = b if b is not None else len(line)
        cells.append(line[s:e])
    # last cell: trailing '|' is the right border — strip it
    return cells


def is_row_start(ln, sep_positions):
    if not ln.strip():
        return False
    for p in sep_positions:
        if p >= len(ln):
            # short line: psql pads rows to full width, so a genuinely short line is not a row
            return False
        if ln[p] != "|":
            return False
    return True


def main():
    src, out = sys.argv[1], sys.argv[2]
    with open(src, "r", encoding="utf-8", errors="replace") as fh:
        lines = fh.read().split("\n")
    sections = split_sections(lines)
    result = {}
    for s in sections:
        big = s["id"] == "14b"  # function definitions: bound continuation capture
        tables = parse_tables(s["lines"], max_cell_lines=(2 if big else 400))
        result[s["id"]] = {
            "title": s["title"],
            "start_line": s["start_line"],
            "n_lines": len(s["lines"]),
            "tables": tables,
        }
    with open(out, "w", encoding="utf-8") as fh:
        json.dump(result, fh, indent=1)
    # summary
    for sid, s in result.items():
        parts = []
        for t in s["tables"]:
            parts.append(f"{len(t['rows'])}/{t['declared']} rows × {len(t['columns'])} cols")
        print(f"{sid:>4}  L{s['start_line']:<6} {s['n_lines']:>5} lines  {s['title'][:60]:<60} {'; '.join(parts)}")


if __name__ == "__main__":
    main()

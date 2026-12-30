"""
Draws labels, QR codes, barcodes, the history of a sample and field records: JSON in on stdin, JSON out on
stdout, progress ("P 40") on stderr. Started by App\\Services\\Spatial\\Worker. It opens no
port, no database and no address, so no code ever leaves the server.

Every place and size is decided by App\\Support\\Tracking\\LabelLayout; all numbers are millimetres.
"""
import base64
import io
import json
import pathlib
import re
import sys
import unicodedata

import segno
from fpdf import FPDF

FONTS = pathlib.Path(__file__).resolve().parent / "fonts"
MM_PER_POINT = 25.4 / 72
LINE = 1.32  # of the font size; Bangla signs go above and below the letters
BANGLA = re.compile("([\u0980-\u09ff\u0964\u0965\u200c\u200d]+(?:\\s+[\u0980-\u09ff\u0964\u0965\u200c\u200d]+)*)")

# Code 128, ISO/IEC 15417: widths of bars and spaces of the symbols 0 to 106.
PATTERNS = (
    "212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 "
    "221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 "
    "231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 "
    "314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 "
    "111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 "
    "114131 311141 411131 211412 211214 211232 2331112"
).split()


def progress(percent):
    print(f"P {int(percent)}", file=sys.stderr, flush=True)


def code128(text):
    """Black bars as (x, width) in modules, and the width of the whole code. Code set B."""
    data = [ord(c) - 32 for c in text]
    symbols = [104, *data, (104 + sum(v * (i + 1) for i, v in enumerate(data))) % 103, 106]
    bars, x = [], 0
    for symbol in symbols:
        for i, width in enumerate(map(int, PATTERNS[symbol])):
            if i % 2 == 0:
                bars.append((x, width))
            x += width
    return bars, x


def qr(url):
    return segno.make(url, error="m", micro=False)


class Document(FPDF):
    def __init__(self, **options):
        super().__init__(unit="mm", **options)
        self.set_auto_page_break(False)
        self.set_margin(0)
        for family in ("NotoSans", "NotoSansBengali"):
            self.add_font(family, "", FONTS / f"{family}-Regular.ttf")
            self.add_font(family, "B", FONTS / f"{family}-Bold.ttf")
        # HarfBuzz joins and moves the signs of Bangla as people write them.
        self.set_text_shaping(True)
        self.c_margin = 0

    def runs(self, text):
        return [(part, "NotoSansBengali" if i % 2 else "NotoSans") for i, part in enumerate(BANGLA.split(text)) if part]

    def width_of(self, text, size, bold=False):
        total = 0
        for part, family in self.runs(text):
            self.set_font(family, "B" if bold else "", size)
            total += self.get_string_width(part)
        return total

    def write_at(self, x, y, text, size, bold=False):
        """y is the top of the line."""
        base = y + size * MM_PER_POINT * 1.04
        for part, family in self.runs(text):
            self.set_font(family, "B" if bold else "", size)
            wide, em = self.get_string_width(part), size * MM_PER_POINT
            # cell() and not text(): only that one uses the shaped letters. Its base line is 0.8 of the font size below y.
            self.set_xy(x, base - 0.8 * em)
            self.cell(wide, em, part)
            x += wide

    def shorten(self, text, size, width, bold=False):
        if self.width_of(text, size, bold) <= width:
            return text
        while text:
            text = text[:-1]
            # Never between a letter and its signs.
            while text and (unicodedata.category(text[-1]) in ("Mn", "Mc") or text[-1] in " \u200c\u200d"):
                text = text[:-1]
            if self.width_of(text + "…", size, bold) <= width:
                break
        return text + "…"

    def rectangles(self, boxes):
        """Many black boxes as one shape, which keeps a file with 1,000 labels small."""
        k, top = self.k, self.h
        self._out("0 g " + " ".join(f"{x * k:.3f} {(top - y - h) * k:.3f} {w * k:.3f} {h * k:.3f} re" for x, y, w, h in boxes) + " f")

    def draw_qr(self, x, y, side, url):
        matrix = [list(row) for row in qr(url).matrix]
        module = side / (len(matrix) + 8)  # four white modules on each side, as ISO/IEC 18004 asks
        boxes = []
        for r, row in enumerate(matrix):
            c = 0
            while c < len(row):
                start = c
                while c < len(row) and row[c]:
                    c += 1
                if c > start:
                    boxes.append((x + (start + 4) * module, y + (r + 4) * module, (c - start) * module, module))
                c += 1
        self.rectangles(boxes)

    def draw_barcode(self, x, y, w, h, text, module):
        bars, width = code128(text)
        left = x + (w - width * module) / 2
        self.rectangles([(left + a * module, y, b * module, h) for a, b in bars])


SMALLEST, READABLE, LARGEST = 4.0, 5.0, 11.0


def fit(pdf, lines, size, w):
    """The rows at this size as (text, bold), and whether they are complete. A sample ID is never cut, it takes a second row."""
    rows, whole = [], True
    for line in lines:
        text, bold = line["text"], line["bold"]
        if pdf.width_of(text, size, bold) <= w:
            rows.append((text, bold))
        elif bold:
            while text:
                cut = next((i for i in range(len(text), 1, -1) if pdf.width_of(text[:i], size, True) <= w), 1)
                hyphen = text.rfind("-", 0, cut) + 1
                if cut < len(text) and hyphen > cut / 2:
                    cut = hyphen
                rows.append((text[:cut], True))
                text = text[cut:]
        else:
            rows.append((pdf.shorten(text, size, w), False))
            whole = False
    return rows, whole


def draw_text(pdf, box, lines):
    """The largest size at which everything fits; below a readable size long lines end with an ellipsis."""
    sizes = [LARGEST - 0.25 * i for i in range(int((LARGEST - SMALLEST) / 0.25) + 1)]
    step = lambda size: size * LINE * MM_PER_POINT
    found = None
    for size in sizes:
        rows, whole = fit(pdf, lines, size, box["w"])
        high = len(rows) * step(size) <= box["h"] + 0.01
        if high and whole and size >= READABLE:
            found = size, rows
            break
        if high and size <= READABLE + 1:
            found = size, rows
            break
    size, rows = found or (SMALLEST, fit(pdf, lines, SMALLEST, box["w"])[0][: max(1, int((box["h"] + 0.01) / step(SMALLEST)))])
    for i, (text, bold) in enumerate(rows):
        pdf.write_at(box["x"], box["y"] + i * step(size), text, size, bold)


def draw_label(pdf, x, y, layout, label):
    at = lambda box: {**box, "x": box["x"] + x, "y": box["y"] + y}
    if layout["qr"]:
        box = at(layout["qr"])
        pdf.draw_qr(box["x"], box["y"], box["side"], label["url"])
    if layout["bar"]:
        box = at(layout["bar"])
        pdf.draw_barcode(box["x"], box["y"], box["w"], box["h"], label["code"], box["module"])
    box = at(layout["code"])
    size = min(9.0, box["h"] / (LINE * MM_PER_POINT))
    while size > 3 and pdf.width_of(label["code"], size, True) > box["w"]:
        size -= 0.25
    pdf.write_at(box["x"] + (box["w"] - pdf.width_of(label["code"], size, True)) / 2, box["y"], label["code"], size, True)
    if label["lines"]:
        draw_text(pdf, at(layout["text"]), label["lines"])


def places(sheet, start):
    """Page and corner of each label, from the first free place on the first sheet."""
    each = sheet["columns"] * sheet["rows"]
    place = start - 1
    while True:
        row, column = divmod(place % each, sheet["columns"])
        yield place // each, sheet["left"] + column * sheet["step_x"], sheet["top"] + row * sheet["step_y"]
        place += 1


def new_labels(sheet):
    pdf = Document(format=(sheet["width"], sheet["height"]))
    pdf.set_title("MetalIndex labels")
    return pdf


def labels(job):
    sheet, layout = job["sheet"], job["layout"]
    pdf, page, last = new_labels(sheet), -1, 0
    for done, (label, (number, x, y)) in enumerate(zip(job["labels"], places(sheet, job["start"])), 1):
        while page < number:
            pdf.add_page()
            page += 1
        draw_label(pdf, x, y, layout, label)
        percent = 5 + 85 * done // len(job["labels"])
        if percent > last:
            last = percent
            progress(percent)
    return bytes(pdf.output())


def test_page(job):
    """The outline of every place and a line of known length: print it on plain paper and measure."""
    sheet, layout = job["sheet"], job["layout"]
    pdf = new_labels(sheet)
    pdf.add_page()
    pdf.set_draw_color(120)
    pdf.set_line_width(0.1)
    for (number, x, y), place in zip(places(sheet, 1), range(1, sheet["columns"] * sheet["rows"] + 1)):
        pdf.rect(x + 0.05, y + 0.05, layout["width"] - 0.1, layout["height"] - 0.1)
        for key in ("qr", "bar"):
            if layout[key]:
                box = layout[key]
                pdf.rect(x + box["x"], y + box["y"], box.get("side", box.get("w")), box.get("side", box.get("h")))
        pdf.write_at(x + 1.5, y + 1, f"{place}", 6, True)
        ruler = 10 * int((layout["width"] - 4) // 10)
        low = y + layout["height"] - 1.5
        pdf.line(x + 2, low, x + 2 + ruler, low)
        pdf.write_at(x + 2, low - 2.6, f"{ruler} mm", 5)
    return bytes(pdf.output())


def symbol(job):
    out = io.BytesIO()
    if job["symbol"] == "qr":
        code = qr(job["url"])
        code.save(out, kind=job["format"], border=4, scale=1 if job["format"] == "svg" else 16, **({"unit": "mm", "xmldecl": False} if job["format"] == "svg" else {}))
        return out.getvalue()
    bars, width = code128(job["code"])
    if job["format"] == "svg":
        # 0.33 mm for a module, ten white ones on each side.
        path = "".join(f"M{x + 10} 0h{w}v50h-{w}z" for x, w in bars)
        return (f'<svg xmlns="http://www.w3.org/2000/svg" width="{(width + 20) * 0.33:.2f}mm" height="20.46mm" viewBox="0 0 {width + 20} 62"><path fill="#fff" d="M0 0h{width + 20}v62H0z"/>'
                f'<path d="{path}"/><text x="{(width + 20) / 2}" y="60" font-family="monospace" font-size="10" text-anchor="middle">{job["code"]}</text></svg>').encode()
    from PIL import Image, ImageDraw, ImageFont
    scale = 6
    picture = Image.new("L", ((width + 20) * scale, 62 * scale), 255)
    draw = ImageDraw.Draw(picture)
    for x, w in bars:
        draw.rectangle([(x + 10) * scale, 0, (x + 10 + w) * scale - 1, 50 * scale], fill=0)
    draw.text(((width + 20) * scale / 2, 51 * scale), job["code"], font=ImageFont.truetype(str(FONTS / "NotoSans-Bold.ttf"), 9 * scale), fill=0, anchor="ma")
    picture.save(out, "PNG", dpi=(18 * 25.4, 18 * 25.4))
    return out.getvalue()


def timeline(job):
    """A4 table with the history of a sample."""
    return document({**job, "blocks": [{"type": "table", "columns": job["columns"], "rows": job["rows"]}]})


def document(job):
    """A4 pages: a title, then blocks one below the other. Rows are as high as their longest cell."""
    pdf = Document(format="A4")
    pdf.set_title(job["title"])
    left, right, bottom, size = 12, 198, 283, 7.5
    step = size * LINE * MM_PER_POINT
    state = {"y": 0.0}

    def wrap(text, width):
        rows = []
        for paragraph in text.split("\n"):
            line = ""
            for word in paragraph.split(" "):
                while pdf.width_of(word, size) > width:  # one word longer than the column
                    cut = next(i for i in range(len(word), 0, -1) if i == 1 or pdf.width_of(word[:i], size) <= width)
                    line and rows.append(line)
                    line = ""
                    rows.append(word[:cut])
                    word = word[cut:]
                longer = f"{line} {word}" if line else word
                if pdf.width_of(longer, size) <= width:
                    line = longer
                else:
                    rows.append(line)
                    line = word
            rows.append(line)
        return rows

    def page():
        pdf.add_page()
        state["y"] = 12
        pdf.write_at(left, 287, pdf.shorten(job["footer"], 6, right - left - 15), 6)
        pdf.write_at(right - 10, 287, str(pdf.page_no()), 6)

    def text(lines):
        for line in lines:
            for row in wrap(line, right - left):
                state["y"] + step <= bottom or page()
                pdf.write_at(left, state["y"], row, size)
                state["y"] += step

    def heading(block):
        state["y"] + 20 <= bottom or page()
        state["y"] += 4
        pdf.write_at(left, state["y"], pdf.shorten(block["text"], 10, right - left, True), 10, True)
        state["y"] += 6

    def table(block):
        columns = block["columns"]  # [name, width]

        def head():
            x = left
            for name, width in columns:
                pdf.write_at(x, state["y"], name, size, True)
                x += width
            state["y"] += step + 0.6
            pdf.set_line_width(0.2)
            pdf.line(left, state["y"], right, state["y"])
            state["y"] += 1

        state["y"] + 3 * step <= bottom or page()
        head()
        for cells in block["rows"]:
            wrapped = [wrap(cell, width - 2) for cell, (_, width) in zip(cells, columns)]
            for at in range(max(map(len, wrapped))):
                if state["y"] + step > bottom:
                    page()
                    head()
                x = left
                for rows, (_, width) in zip(wrapped, columns):
                    if at < len(rows):
                        pdf.write_at(x, state["y"], rows[at], size)
                    x += width
                state["y"] += step
            pdf.set_line_width(0.05)
            pdf.line(left, state["y"] + 0.4, right, state["y"] + 0.4)
            state["y"] += 1.2
            worked()

    def pictures(block):
        """Three beside each other, each with its text below it."""
        wide, high = (right - left - 8) / 3, block["height"]
        for i in range(0, len(block["items"]), 3):
            some = block["items"][i:i + 3]
            texts = [[row for line in item["lines"] for row in wrap(line, wide)] for item in some]
            tall = high + 1 + max(map(len, texts)) * step + 3
            state["y"] + tall <= bottom or page()
            for column, (item, rows) in enumerate(zip(some, texts)):
                x = left + column * (wide + 4)
                pdf.image(io.BytesIO(base64.b64decode(item["image"])), x, state["y"], wide, high, keep_aspect_ratio=True)
                for n, row in enumerate(rows):
                    pdf.write_at(x, state["y"] + high + 1 + n * step, row, size)
                worked()
            state["y"] += tall

    total = sum(len(b.get("rows", b.get("items", []))) for b in job["blocks"])
    done = {"n": 0}

    def worked():
        done["n"] += 1
        done["n"] % 50 or progress(5 + 85 * done["n"] // total)

    page()
    pdf.write_at(left, state["y"], pdf.shorten(job["title"], 14, right - left, True), 14, True)
    state["y"] += 8
    text(job["about"])
    state["y"] += 2
    for block in job["blocks"]:
        {"heading": heading, "text": lambda b: text(b["lines"]), "table": table, "pictures": pictures}[block["type"]](block)
    return bytes(pdf.output())


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    job = json.load(sys.stdin)
    progress(3)
    made = {"labels": labels, "test_page": test_page, "symbol": symbol, "timeline": timeline, "document": document}[job["task"]](job)
    json.dump({"file": base64.b64encode(made).decode()}, sys.stdout)


if __name__ == "__main__":
    main()

"""
Reads a label PDF or an image on stdin back, like a scanner does: page sizes, codes with their
places, and the places of the text, all in millimetres. Used by tests/Feature/Tracking/LabelPrintTest.php.
Needs requirements-dev.txt.
"""
import io
import json
import sys

import pypdfium2
import zxingcpp
from PIL import Image

DPI = 300
MM = 25.4 / 72


def codes(image, dpi):
    mm = 25.4 / dpi
    found = []
    for code in zxingcpp.read_barcodes(image):
        corners = [code.position.top_left, code.position.top_right, code.position.bottom_left, code.position.bottom_right]
        xs, ys = [p.x * mm for p in corners], [p.y * mm for p in corners]
        found.append({"format": str(code.format).split(".")[-1], "text": code.text, "box": [min(xs), min(ys), max(xs), max(ys)]})
    return found


raw = sys.stdin.buffer.read()
if raw[:4] != b"%PDF":
    print(json.dumps(codes(Image.open(io.BytesIO(raw)).convert("L"), DPI)))
    sys.exit()
pages = []
for page in pypdfium2.PdfDocument(raw):
    width, height = page.get_size()
    texts = []
    for item in page.get_objects(filter=[pypdfium2.raw.FPDF_PAGEOBJ_TEXT]):
        left, bottom, right, top = item.get_bounds()
        texts.append([left * MM, (height - top) * MM, right * MM, (height - bottom) * MM])
    pages.append({"width": width * MM, "height": height * MM, "texts": texts, "codes": codes(page.render(scale=DPI / 72).to_pil().convert("L"), DPI)})
print(json.dumps(pages))

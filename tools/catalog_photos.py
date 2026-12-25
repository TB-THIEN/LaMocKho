"""Map supplier photos to Product Master by old SKU and matching product name.

Run from the project root with Python, openpyxl and Pillow. No database changes.
"""
import io
import json
import re
import unicodedata
import zipfile
from pathlib import Path
from xml.etree import ElementTree as ET

from openpyxl import load_workbook
from PIL import Image, ImageOps


def key(text):
    return re.sub(r'[^A-Z0-9]', '', unicodedata.normalize('NFD', str(text).upper().replace('Đ','D')))


def supplier_rows(source):
    # Keep both versions and the original cells. A code can denote multiple variants.
    result = {}
    for version, path in [('DCS', source), ('Gốc', source.with_name(source.name.replace('.DCS.', '.')))]:
        book = load_workbook(path, read_only=True, data_only=True)
        for n, sheet in enumerate(book, 1):
            if n > 6:  # last sheet is a quantity list without supplier codes
                break
            names = {}
            for merged in ET.fromstring(book._archive.read(sheet._worksheet_path)).findall('.//{*}mergeCell'):
                match = re.fullmatch(r'B(\d+):B(\d+)', merged.attrib['ref'])
                if match:
                    start, end = map(int, match.groups())
                    names.update({i: start for i in range(start, end + 1)})
            rows = list(sheet.values)
            price_index = [6, 6, 7, 6, 8, 6][n-1]
            for i, row in enumerate(rows, 1):
                name = rows[names.get(i, i)-1][1]
                if not name or not re.fullmatch(r'[A-Z]+(?:\.[A-Z0-9]+){2,}', str(row[2]).strip()):
                    continue
                raw = [f'{chr(65+j)}: {row[j]}' for j in (price_index,price_index+1) if row[j] is not None]
                reference = f'{version}-{n}-{i}'
                result[reference] = dict(id=reference, ma_hang=str(row[2]).strip(), ten_hang=' '.join(name.split()),
                    ten_ncc=f'Chị Thơm · {version} · {sheet.title.strip()} · dòng {i}',
                    chat_lieu=row[5 if n==5 else 4], quy_cach=row[3] if isinstance(row[3],str) else None,
                    cells=' · '.join(raw))
        book.close()
    return result


def main():
    base = Path('tài liệu')
    book = load_workbook(base / 'Data_La_Moc.xlsx', read_only=True, data_only=True)
    products = list(book.active.values)[1:]
    codes = {}
    for r in products:
        if r[10] and r[3]:
            codes.setdefault((key(r[10]), key(r[3])), set()).add(str(r[2]))
    source = next(p for p in base.glob('FILE*/**/*.DCS.xlsx') if p.stat().st_size > 10000)
    references = supplier_rows(source)
    Path('resources/supplier-samples.json').write_text(json.dumps(references, ensure_ascii=False, indent=2), encoding='utf8')
    print(len(references), 'supplier references')
    target = Path('public/assets/mau')
    target.mkdir(exist_ok=True)
    found = set()
    with zipfile.ZipFile(source) as z:
        for n, sheet in enumerate(load_workbook(source, read_only=True, data_only=True), 1):
            rows = list(sheet.values)
            rel = ET.fromstring(z.read(f'xl/drawings/_rels/drawing{n}.xml.rels'))
            images = {r.attrib['Id']: r.attrib['Target'] for r in rel}
            for anchor in ET.fromstring(z.read(f'xl/drawings/drawing{n}.xml')):
                pic = anchor.find('.//{*}blip')
                if pic is None or int(anchor.findtext('./{*}from/{*}col')) < 4:
                    continue
                row = int(anchor.findtext('./{*}from/{*}row'))
                if row >= len(rows):
                    continue
                matches = codes.get((key(rows[row][2]), key(rows[row][1])), set())
                sku = next(iter(matches)) if len(matches) == 1 else None
                if not sku or sku in found or not re.fullmatch('[A-Za-z0-9_-]+', sku):
                    continue
                link = pic.get('{http://schemas.openxmlformats.org/officeDocument/2006/relationships}embed')
                image = Image.open(io.BytesIO(z.read('xl/media/' + Path(images[link]).name)))
                image = ImageOps.exif_transpose(image).convert('RGBA')
                image.thumbnail((560, 560))
                image.save(target / (sku + '.webp'), quality=85)
                found.add(sku)
    sizes = {str(r[2]): [round(float(x) * 10) for x in r[5:8]] for r in products
             if all(isinstance(x, (float, int)) and x > 0 for x in r[5:8])}
    Path('resources/catalog.json').write_text(json.dumps({'photos': sorted(found), 'mm': sizes}), encoding='utf8')
    print(len(found), 'photos,', len(sizes), 'sizes')


if __name__ == '__main__':
    main()

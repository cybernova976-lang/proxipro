"""Prepare the external corner benchmark from the Mendeley Data v1 zip (CC BY 4.0)."""
import csv
import io
import json
import sys
import zipfile
from pathlib import Path

from PIL import Image

# Fixed list of paired jpg/csv records with in-frame annotations, sampled
# separately from SmartDoc. Do not select or drop pages by prediction score.
IDS = (629, 989, 135, 768, 577, 687, 970, 1004, 724, 217, 1054, 709, 841, 594,
       892, 1018, 1096, 982, 704, 467, 757, 817, 897, 838, 1057, 1027, 564,
       946, 836, 538, 597, 971, 473, 493, 567, 997, 801, 631)


def prepare(archive, target):
    target.mkdir(parents=True, exist_ok=True)
    samples = []
    with zipfile.ZipFile(archive) as dataset:
        for record in IDS:
            name = f'All My Dataset/({record})'
            row = next(csv.reader(io.StringIO(dataset.read(name + '.csv').decode('utf-8-sig'))))
            with Image.open(io.BytesIO(dataset.read(name + '.jpg'))) as photo:
                w, h = photo.size
                size = (round(400*w/max(w, h)), round(400*h/max(w, h)))
                orientation = photo.getexif().get(274, 1)
                # The CSV uses display coordinates in counterclockwise order.
                # Compare with decoded JPEG pixels in clockwise order.
                if orientation in (6, 8):
                    w, h = h, w
                corners = [[float(row[k])/w, float(row[k+1])/h] for k in (6, 4, 2, 0)]
                if orientation == 3:
                    corners = [[1-x, 1-y] for x, y in corners]
                elif orientation == 6:
                    corners = [[y, 1-x] for x, y in corners]
                elif orientation == 8:
                    corners = [[1-y, x] for x, y in corners]
                if any(not 0 <= v <= 1 for point in corners for v in point):
                    raise ValueError(f'Unexpected coordinates for record {record}')
                photo.draft('RGB', size)
                rgba = photo.resize(size, Image.Resampling.LANCZOS).convert('RGBA')
            filename = f'{record}.rgba'
            (target / filename).write_bytes(rgba.tobytes())
            samples.append(dict(file=filename, source=name, corners=corners, width=size[0],
                                height=size[1], split='external'))
    (target / 'frames.json').write_text(json.dumps(samples), encoding='utf-8')


if __name__ == '__main__':
    prepare(Path(sys.argv[1]), Path(sys.argv[2]))

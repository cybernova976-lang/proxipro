"""Prepare local thumbnails and labels from the official SmartDoc 2015 Ch1 v2 release."""
import csv
import gzip
import hashlib
import io
import json
import sys
import tarfile
import zlib
from collections import defaultdict
from pathlib import Path

from PIL import Image


def prepare(archive, target, sequence=False, test_only=False):
    with archive.open('rb') as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    if digest != '3acb8be143fc86c507d90d298097cba762e91a3abf7e2d35ccd5303e13a79eae':
        raise ValueError('Expected SmartDoc 2015 v2.0.0 frames.tar.gz')
    with tarfile.open(archive, 'r|gz') as tar:
        member = next(m for m in tar if m.name == 'metadata.csv.gz')
        metadata = gzip.decompress(tar.extractfile(member).read()).decode()
    clips = defaultdict(list)
    for row in csv.DictReader(metadata.splitlines()):
        if test_only and int(row['model_subid']) != 4:
            continue
        clips[row['bg_name'], row['model_name']].append(row)
    # Keep every view of each physical page in the same split, across all backgrounds.
    frames = {}
    for clip in clips.values():
        clip.sort(key=lambda row: int(row['frame_index']))
        if sequence:
            for index, row in enumerate(clip[::3]):
                frames[row['image_path']] = dict(row, step=index, count=len(clip))
            continue
        for i in range(12):
            row = clip[(2*i+1)*len(clip)//24]
            frames[row['image_path']] = row
    print(len(clips), 'clips,', sum(map(len, clips.values())), 'frames,', len(frames), 'samples', flush=True)
    target.mkdir(parents=True, exist_ok=True)
    samples = []
    with tarfile.open(archive, 'r|gz') as tar:
        for member in tar:
            row = frames.pop(member.name, None)
            if not row:
                continue
            size = (320, 180) if sequence else (400, 225)
            with Image.open(io.BytesIO(tar.extractfile(member).read())) as photo:
                w, h = photo.size
                photo.draft('RGB', size)
                rgba = photo.resize(size, Image.Resampling.LANCZOS).convert('RGBA')
            name = f'{len(samples)}.rgba' + ('.z' if sequence else '')
            payload = rgba.tobytes()
            (target / name).write_bytes(zlib.compress(payload, 1) if sequence else payload)
            corners = [[float(row[p+'_x'])/w, float(row[p+'_y'])/h] for p in ('tl', 'tr', 'br', 'bl')]
            samples.append(dict(file=name, width=size[0], height=size[1], corners=corners, source=member.name,
                                split=['train', 'train', 'train', 'dev', 'test'][int(row['model_subid'])]))
            if sequence:
                # The archive has frame indices, not the original variable timestamps.
                samples[-1].update(clip=member.name.rsplit('/',1)[0], step=row['step'],
                                   time=round(30000*row['step']/row['count']))
                if len(samples)%1500 == 0:
                    print(len(samples), 'frames prepared', flush=True)
    if frames or not samples:
        raise ValueError('Incomplete SmartDoc archive')
    (target / 'frames.json').write_text(json.dumps(samples), encoding='utf-8')


if __name__ == '__main__':
    prepare(Path(sys.argv[1]), Path(sys.argv[2]), '--sequence' in sys.argv[3:], '--test-only' in sys.argv[3:])

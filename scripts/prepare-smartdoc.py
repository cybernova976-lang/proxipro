"""Prepare local thumbnails and labels from the official SmartDoc 2015 Ch1 v2 release."""
import csv
import gzip
import hashlib
import io
import json
import sys
import tarfile
from collections import defaultdict
from pathlib import Path

from PIL import Image


def prepare(archive, target):
    with archive.open('rb') as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    if digest != '3acb8be143fc86c507d90d298097cba762e91a3abf7e2d35ccd5303e13a79eae':
        raise ValueError('Expected SmartDoc 2015 v2.0.0 frames.tar.gz')
    with tarfile.open(archive, 'r|gz') as tar:
        member = next(m for m in tar if m.name == 'metadata.csv.gz')
        metadata = gzip.decompress(tar.extractfile(member).read()).decode()
    clips = defaultdict(list)
    for row in csv.DictReader(metadata.splitlines()):
        clips[row['bg_name'], row['model_name']].append(row)
    # Keep every view of each physical page in the same split, across all backgrounds.
    frames = {}
    for clip in clips.values():
        clip.sort(key=lambda row: int(row['frame_index']))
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
            with Image.open(io.BytesIO(tar.extractfile(member).read())) as photo:
                w, h = photo.size
                photo.draft('RGB', (400, 225))
                rgba = photo.resize((400, 225), Image.Resampling.LANCZOS).convert('RGBA')
            name = f'{len(samples)}.rgba'
            (target / name).write_bytes(rgba.tobytes())
            corners = [[float(row[p+'_x'])/w, float(row[p+'_y'])/h] for p in ('tl', 'tr', 'br', 'bl')]
            samples.append(dict(file=name, width=400, height=225, corners=corners, source=member.name,
                                split=['train', 'train', 'train', 'dev', 'test'][int(row['model_subid'])]))
    if frames or not samples:
        raise ValueError('Incomplete SmartDoc archive')
    (target / 'frames.json').write_text(json.dumps(samples), encoding='utf-8')


if __name__ == '__main__':
    prepare(Path(sys.argv[1]), Path(sys.argv[2]))

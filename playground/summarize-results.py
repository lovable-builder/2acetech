#!/usr/bin/env python3
"""Reads the result files of playground/run-all.sh and prints every false assertion, FAIL line or ERROR."""
import glob
import json
import os
import sys

out = sys.argv[1] if len(sys.argv) > 1 else '/tmp/2acetech-tests'
exits = dict(line.split() for line in open(out + '/exits.txt'))
print('blueprints run:', len(exits), '| non-zero exit:', [k for k, v in exits.items() if v != 'exit=0'])
files = sorted(glob.glob(out + '/_*-result.json'))
print('result files:', len(files))


def walk(o, path=''):
    if isinstance(o, dict):
        for k, v in o.items():
            yield from walk(v, path + '/' + str(k))
    elif isinstance(o, list):
        for i, v in enumerate(o):
            yield from walk(v, path + '/' + str(i))
    else:
        yield path, o


bad = 0
for f in files:
    name = os.path.basename(f)
    try:
        data = json.load(open(f))
    except ValueError as e:
        print('UNREADABLE', name, e)
        bad += 1
        continue
    for path, v in walk(data):
        if v is False or (isinstance(v, str) and ('FAIL' in v or v.startswith('ERROR'))) or path.endswith('/ERROR'):
            print('FAILED', name, path, repr(v)[:150])
            bad += 1
print('failed assertions:', bad)
sys.exit(1 if bad else 0)

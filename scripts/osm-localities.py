"""Pull localities (suburb / neighbourhood / quarter), villages and hamlets
out of an OSM .pbf as TSV: name, place, lat, lng. The area list is in English
like the post-office names: name:en or a Latin name first, else a Hindi /
Marathi (Devanagari) name spelt in English by hindi_roman.py. Hamlets (the
purwa / majra of a village) are most of what OSM has in UP and Bihar beyond
the villages that already have a post office."""
import re
import sys

import os

import osmium

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from hindi_roman import is_devanagari, romanize  # noqa: E402

PLACES = {'suburb', 'neighbourhood', 'quarter', 'village', 'hamlet'}
LATIN = re.compile(r"^[A-Za-z0-9 .,'()&/\-]+$")


def pick_name(tags):
    for key in ('name:en', 'name'):
        value = (tags.get(key) or '').strip()
        if value and LATIN.match(value) and re.search('[A-Za-z]{3}', value):
            return re.sub(r'\s+', ' ', value)
    for key in ('name:hi', 'name', 'name:mr'):
        value = (tags.get(key) or '').strip()
        if value and is_devanagari(value):
            latin = romanize(value)
            if LATIN.match(latin) and re.search('[A-Za-z]{3}', latin):
                return latin
    return None


class Handler(osmium.SimpleHandler):
    def __init__(self, out):
        super().__init__()
        self.out = out
        self.count = 0

    def node(self, n):
        place = n.tags.get('place')
        if place not in PLACES:
            return
        name = pick_name(n.tags)
        if not name or not n.location.valid():
            return
        self.out.write(f'{name}\t{place}\t{n.location.lat:.5f}\t{n.location.lon:.5f}\n')
        self.count += 1


with open(sys.argv[2], 'w') as out:
    handler = Handler(out)
    handler.apply_file(sys.argv[1])
    print(handler.count, 'places')

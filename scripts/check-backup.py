#!/usr/bin/env python3
"""Require a matching dependency lock and runtime provenance for restoration."""
import pathlib, sys, tarfile
ROOT=pathlib.Path(__file__).resolve().parent.parent
def check(bundle, from_development=False):
    if from_development: raise ValueError('No legacy migration is configured for this project.')
    with tarfile.open(bundle/'site-code.tar.gz','r:gz') as archive:
        entry=archive.extractfile('composer.lock')
        if entry is None: raise ValueError('Backup has no dependency lock.')
        lock=entry.read()
    if lock!=(ROOT/'composer.lock').read_bytes() or (bundle/'provenance.json').read_bytes()!=(ROOT/'build/provenance.json').read_bytes():
        raise ValueError('Backup dependencies differ. Use matching source and provenance; plan migrations separately.')
if __name__=='__main__':
    if len(sys.argv)!=2: sys.exit('Usage: check-backup.py BACKUP_DIRECTORY')
    check(pathlib.Path(sys.argv[1]))

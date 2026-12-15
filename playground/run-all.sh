#!/bin/bash
# Runs every regression blueprint (4 at a time) and prints what failed.
#   playground/run-all.sh [output-dir]
# The exit code of wp-playground-cli does not reflect a failed assertion, so the result files are read.
# Needs `npm install` first. Run it from anywhere; it works from the repository root.
cd "$(dirname "$0")/.." || exit 1
OUT=${1:-/tmp/2acetech-tests}
rm -rf "$OUT"; mkdir -p "$OUT"; rm -f playground/_*-result.json
ls playground/blueprint.*-test.json playground/blueprint.seasons-save-*.json playground/blueprint.cleaner-failures.json | sort -u > "$OUT/list.txt"
MOUNTS=""
for p in wp-content/plugins/2ace-*; do MOUNTS="$MOUNTS --mount=./$p:/wordpress/$p"; done
run() {
	n=$(basename "$1" .json)
	npx wp-playground-cli run-blueprint --blueprint="./$1" --mount-before-install=./wp-content/themes/2acetech:/wordpress/wp-content/themes/2acetech $3 --mount=./playground:/playground > "$2/$n.log" 2>&1
	echo "$n exit=$?" >> "$2/exits.txt"
}
export -f run
xargs -P 4 -I{} bash -c "run {} '$OUT' '$MOUNTS'" < "$OUT/list.txt"
cp playground/_*-result.json "$OUT/" 2>/dev/null
python3 playground/summarize-results.py "$OUT"

#!/usr/bin/env bash
# Mesure du poids d'une vidéo à plusieurs qualités (coût des données pour le spectateur).
# Usage : outils/mesure_donnees.sh fichier.mp4 [secondes=60]
# Prérequis : ffmpeg avec libx264. Résultat : taille en octets de chaque version, sur la durée mesurée.
set -euo pipefail
src="${1:?fichier vidéo en argument}"; dur="${2:-60}"
tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
echo "qualite;octets_pour_${dur}s;ko_par_seconde"
orig=$(ffmpeg -v error -y -t "$dur" -i "$src" -c copy "$tmp/orig.mp4" && stat -c%s "$tmp/orig.mp4")
echo "original;$orig;$((orig/1024/dur))"
for h in 720 480 360 240; do
  case $h in 720) mx=1800;; 480) mx=900;; 360) mx=500;; 240) mx=250;; esac
  ffmpeg -v error -y -t "$dur" -i "$src" -vf "scale=-2:$h" -c:v libx264 -preset veryfast -crf 28 \
    -maxrate "${mx}k" -bufsize 2M -c:a aac -b:a 64k -movflags +faststart "$tmp/$h.mp4"
  t=$(stat -c%s "$tmp/$h.mp4"); echo "${h}p;$t;$((t/1024/dur))"
done

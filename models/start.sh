#!/bin/bash
# The site runs this by itself when a review needs the model. Only this computer can reach it.
unset DYLD_LIBRARY_PATH LD_LIBRARY_PATH # XAMPP's own copies break other programs
PATH=/opt/homebrew/bin:/usr/local/bin:$PATH
# A Mac uses models/local, a server uses models/live.
[ "$(uname)" = Darwin ] && folder=local || folder=live
cd "$(dirname "$0")/$folder" || exit 1
command -v llama-server >/dev/null || { echo "llama.cpp is missing. On a Mac: brew install llama.cpp"; exit 1; }
model=""; eyes=""
for f in *.gguf; do
  [ -f "$f" ] || continue
  case "$f" in
    mmproj*) [ -n "$eyes" ] && { echo "Keep only one mmproj file in $(pwd)"; exit 1; }; eyes="$f" ;;
    *) [ -n "$model" ] && { echo "Keep only one model in $(pwd)"; exit 1; }; model="$f" ;;
  esac
done
[ -n "$model" ] && [ -n "$eyes" ] || { echo "Put the model .gguf and its mmproj .gguf in $(pwd)"; exit 1; }
echo "Starting $model"
exec llama-server -m "$model" --mmproj "$eyes" --host 127.0.0.1 --port "${1:-8199}" -c 40960 -np 1 -cram 0 --sleep-idle-seconds 600

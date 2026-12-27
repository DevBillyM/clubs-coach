# Run your own AI model

Two files go in each folder. They're ready to use, nothing to extract. They never go to GitHub, which has a 100MB limit.

| Folder | Used on | Page | Files |
|---|---|---|---|
| `models/local/` | Your Mac, 16GB memory or more | huggingface.co/unsloth/Qwen3.5-9B-GGUF | `Qwen3.5-9B-Q4_K_M.gguf` and `mmproj-F16.gguf` |
| `models/live/` | The live server, 24GB graphics card | huggingface.co/unsloth/Qwen3.8-27B-GGUF | `Qwen3.8-27B-UD-Q4_K_M.gguf` and `mmproj-F16.gguf` |

The site picks the folder itself: a Mac uses `local`, a server uses `live`. Both second files have the same name but are different, so don't mix them up. On a server with no graphics card, put the Mac pair in `live` instead.

1. Install llama.cpp. Mac: `brew install llama.cpp`. Server: github.com/ggml-org/llama.cpp
2. In `config.php` set `const AI = 'local';` (add the line if it isn't there).
3. Open `setup.php` and press **Test the AI with a short clip**.

The site starts the model itself when a review needs it, on your Mac and on the live server. The first one takes a minute or so while it loads. After 10 minutes with nothing to do it frees the memory. If it won't start, the reason is in `storage/model.log`.

To stop it: `pkill llama-server`. To go back to Gemini, set it to `'gemini'`.

**Site and model on different servers:** run `bash models/start.sh` on the graphics card server, then on the site's server run `ssh -N -L 8080:127.0.0.1:8080 user@gpu-server`. Nothing is open to the internet and no settings change.

Your own model looks at 1 still a second, where Gemini gets 4 frames. Raise it with `const LOCAL_FPS = 2;` in `config.php`, but it's slower and needs a bigger `-c` in `start.sh`.

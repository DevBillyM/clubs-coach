# Run your own AI model

Put two files in this folder, both from the same page. They're ready to use, nothing to extract.

| Where | Page | Files |
|---|---|---|
| Graphics card server, 24GB | huggingface.co/unsloth/Qwen3.8-27B-GGUF | `Qwen3.8-27B-UD-Q4_K_M.gguf` and `mmproj-F16.gguf` |
| Mac with 16GB memory or more | huggingface.co/unsloth/Qwen3.5-9B-GGUF | `Qwen3.5-9B-Q4_K_M.gguf` and `mmproj-F16.gguf` |

The two mmproj files share a name but are different, so keep one pair here at a time.

1. Install llama.cpp. Mac: `brew install llama.cpp`. Server: github.com/ggml-org/llama.cpp
2. Run `bash models/start.sh` and leave it open.
3. In `config.php` set `const AI = 'local';` (add the line if it isn't there).
4. Open `setup.php` and press **Test the AI with a short clip**.

To go back, set it to `'gemini'`.

**Site and model on different servers:** start the model on the graphics card server, then on the site's server run `ssh -N -L 8080:127.0.0.1:8080 user@gpu-server`. Nothing is open to the internet and no settings change.

Your own model looks at 1 still a second, where Gemini gets 4 frames. Raise it with `const LOCAL_FPS = 2;` in `config.php`, but it's slower and needs a bigger `-c` in `start.sh`.

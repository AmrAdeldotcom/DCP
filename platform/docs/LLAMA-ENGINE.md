# DCP bundled llama.cpp engine

DCP uses the upstream `ggml-org/llama.cpp` source as its single bundled local inference engine. The DCP chat interface remains the DCP interface; the upstream llama.cpp Web UI is deliberately disabled for DCP-managed sessions.

## What is included

- Upstream source snapshot: `llama.cpp/` (including GGUF readers/writers, Hugging Face conversion scripts, LoRA conversion utilities, examples, training examples, requirements and backend source).
- Native runtime folders: `dcp-env/runtime/llama/<platform>/`.
- DCP model store: `Models/<OS>/`.
- DCP terminal commands: `platform/scripts/dcp-llama-*`.
- Local inference API: `llama-server` bound to loopback and registered as a DCP-managed OpenAI-compatible provider.

## Model storage boundary

All DCP-managed model assets are stored in the installation-level `Models/<OS>/` tree, outside `Platform/` and outside the private SQLite/UserData directory. On macOS the active root is `Models/macOS/`:

- `gguf/` — ready-to-run GGUF models; imported custom GGUF copies are under `gguf/custom/`.
- `raw/` — copied Hugging Face / Safetensors / PyTorch source folders, including configuration and tokenizer files.
- `converted/` — converted GGUF files.
- `quantized/` — quantized GGUF outputs.
- `adapters/` — LoRA and other supported adapter artifacts.
- `datasets/` — training and calibration datasets.
- `checkpoints/` — training checkpoints.
- `exports/` — exported models and adapters.
- `cache/huggingface/` — model snapshots downloaded by supported upstream conversion/download workflows.
- `cache/imatrix/` — importance matrices.
- `staging/` — temporary split, merge and conversion outputs.

DCP downloads and imports into its own model tree. Existing GGUF imports and raw model folder imports are copied, size-checked and SHA-256 verified; original files are not moved, deleted or used as runtime dependencies. DCP rejects symlinks in imported raw model folders. Model manifests and runtime state are stored separately from the model weights. The `DCP_MODELS_DIR` environment override is used by the DCP process and terminal scripts so all workflows resolve the same per-device root.

## Runtime compatibility

The Windows and Linux CPU packages are official upstream CPU builds with dynamically selectable CPU backends. They include a baseline backend and optimized variants (including SSE4.2, AVX-family and newer CPU variants where supplied by upstream). The Mac Intel runtime is built locally with `GGML_CPU_ALL_VARIANTS=ON` and `GGML_NATIVE=OFF` so the package is not tied to the build Mac's CPU instruction set.

The CPU runtime is the safe fallback. A CPU binary built for x86-64 with SSE4.2 can run on AVX2/AVX-512 CPUs, but it cannot run on an x86 CPU lacking SSE4.2 or on ARM. DCP therefore uses the upstream dynamic CPU-variant mechanism where available, and ships separate ARM64 packages when built for ARM.

Optional GPU backends are kept separate from the default CPU runtime so an unsupported graphics driver cannot prevent DCP from starting. The included source has Metal, Vulkan, CUDA, ROCm and SYCL build paths. The current Mac Metal module is kept under `macos-x64/optional/metal`; it is not loaded by default because the initial driver smoke test stalled during Metal backend initialization. Vulkan runtime archives are stored under `optional/vulkan` when present. GPU selection remains opt-in until a backend passes a device-specific smoke test.

## Conversion and quantization workflow

1. Copy the raw model folder into `models/raw/`.
2. Convert a supported Hugging Face model to F16 GGUF with `dcp-llama-convert.sh` (macOS/Linux) or `dcp-llama-convert.ps1` (Windows).
3. Quantize the converted GGUF with `dcp-llama-quantize.sh` or `dcp-llama-quantize.ps1`, selecting a type such as `Q4_K_M`, `Q5_K_M` or `Q8_0`.
4. For importance-matrix quantization, prepare a representative text corpus in `models/datasets/` and run `dcp-llama-imatrix` before quantization.
5. Use `dcp-llama-split` / `dcp-llama-merge` for GGUF splitting and merging.

The raw conversion path requires the Python packages listed in `vendor/llama.cpp/requirements/requirements-convert_hf_to_gguf.txt`. DCP keeps those upstream requirements with the source; they are installed into a DCP-managed Python environment only when the conversion workflow is set up. Conversion support depends on the model architecture and upstream converter support; arbitrary `.bin`, `.pth` or `.safetensors` files are not guaranteed to convert.

## Training

The upstream training examples and `llama-finetune` utility are included when built for the target platform. The macOS runtime currently includes the upstream `llama-finetune` executable and training example sources, but this is an experimental, architecture-limited path, not a general-purpose trainer. Training support depends on the exact model architecture, training format, dataset, precision, RAM and backend. It cannot fine-tune every model family, and it is not a substitute for a full PyTorch/Transformers + PEFT training stack. The executable and source availability must be verified per packaged OS/architecture; do not assume every build includes it. Adapter conversion utilities are included in the source tree.

## Memory behavior

DCP uses llama.cpp's memory-mapped model loading by default. `mmap` maps model files and lets the operating system page required file regions into RAM; it does not mean a dense model can execute a token using only a small arbitrary subset of its weights. Dense models still need their layers for each token. Mixture-of-Experts models can activate only selected experts per token. KV-cache sizing/quantization, CPU/GPU offload and context length also affect memory use. Paging a model larger than physical RAM may work but can be extremely slow on SSD-backed systems.

## DCP process lifecycle

DCP starts `llama-server` as a DCP-managed local service, registers it as an OpenAI-compatible provider, and disables the upstream llama.cpp Web UI. When the desktop app closes, the native wrapper calls the authenticated loopback shutdown endpoint, asks DCP to stop its managed llama.cpp process, then terminates its own PHP server and releases the DCP port. The wrapper also has a verified stale-PHP recovery marker and a single-instance lock.

## Terminal commands

The integrated DCP Terminal prepends the platform's bundled llama runtime `bin/` and `platform/scripts/` to its process PATH. Useful commands include:

- `llama-server --help`
- `llama-quantize --help`
- `llama-imatrix --help`
- `llama-gguf-split --help`
- `llama-finetune --help`
- `dcp-llama-convert.sh <raw-model-dir> [name] [f16|bf16|f32]`
- `dcp-llama-quantize.sh <input.gguf> <quant-type> [output.gguf]`
- `dcp-llama-imatrix.sh <model.gguf> <calibration.txt> [output.imatrix]`

On Windows, use the corresponding `.ps1` commands.

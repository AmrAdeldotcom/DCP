# DCP Local Inference Engine — llama.cpp / GGML

## Ownership and integration

DCP bundles the upstream `ggml-org/llama.cpp` source under `llama.cpp` and a platform-native runtime under `dcp-env/runtime/llama/<platform>/bin`. The PHP Local AI service prefers this bundled runtime over a separately installed system copy. The DCP chat remains the primary user interface and calls the local `llama-server` OpenAI-compatible API. The upstream Llama Chat UI is not copied into, substituted for, or merged with the DCP chat UI; it remains an optional upstream diagnostic/reference interface inside `llama-server` builds.

Rust/DCP orchestration can be added later around the stable C API or HTTP API. GGML remains responsible for tensor kernels, backend selection, memory mapping and inference. Do not fork/rewrite tensor math in Rust as part of this integration.

## Source tree included for future DPE work

The full upstream source snapshot is retained in `llama.cpp`, including GGML, GGUF Python tools, model conversion scripts, server, CLI, examples, quantization, imatrix, LoRA utilities, multimodal tools, tests, documentation and training example sources. See `llama.cpp/LLAMA-CPP-SNAPSHOT.md` for the source archive checksum and provenance.

## DCP model store

All DCP-managed models and related assets belong under `Models/<OS>/` inside the DCP installation:

- `gguf/` — imported and directly runnable GGUF models
- `raw/` — original Hugging Face/safetensors/PyTorch model source files
- `converted/` — converted GGUF files before quantization
- `quantized/` — quantized GGUF output
- `adapters/` — LoRA and other adapter files
- `datasets/` — local training/evaluation datasets
- `checkpoints/` — training checkpoints and resumable state
- `exports/` — exported models/adapters
- `cache/huggingface/` — Hugging Face snapshots downloaded by llama.cpp
- `staging/` — temporary conversion/quantization inputs and outputs

Do not place model weights in the source checkout, `build/`, or the PHP runtime directory. Do not delete original raw weights after conversion unless the user explicitly requests it. Importing an existing GGUF file or raw Hugging Face model folder copies it into the DCP model store and verifies copied file sizes and SHA-256 hashes; it must not silently leave the only copy outside DCP. The raw-folder importer accepts directories containing supported tensor files (.safetensors, .bin, .pt or .pth), and preserves config/tokenizer files and relative folder structure.

## Supported model workflows

1. **GGUF inference:** use `llama-server` or `llama-cli` with local GGUF files. Multi-shard and multimodal model assets must retain their expected directory layout; vision/audio/video models may require a separate `mmproj` GGUF.
2. **Raw model conversion:** use `convert_hf_to_gguf.py` (or the matching legacy converter) for architectures and source layouts supported by the current upstream converter. Raw safetensors/PyTorch files are not automatically runnable by llama.cpp, and arbitrary architectures are not guaranteed to convert.
3. **Quantization:** convert raw supported weights to a high-precision GGUF first, then run `llama-quantize` to create a smaller GGUF. Quantization is lossy; retain the original and converted high-precision model. Use `llama-imatrix` to generate an importance matrix when appropriate. Use quantizer `--max-buffer-size` and resumable `--state-file` options for constrained-memory conversion jobs.
4. **LoRA/adapters:** retain adapter files in `adapters/`; use upstream conversion/export utilities where the source architecture is supported. `llama-server` supports LoRA adapter loading for compatible model families.
5. **Training:** the current macOS runtime contains the upstream `llama-finetune` executable, but its upstream training path is experimental/WIP and architecture-limited. It is not a general-purpose fine-tuning framework and cannot train every model. Full training stacks such as PyTorch/Transformers + PEFT remain separate, optional, large and hardware-specific; they are not bundled into the DCP desktop runtime. Other OS packages must be checked independently for the training binary.
6. **Multimodal:** retain model weights and `mmproj` assets together. The upstream multimodal runtime covers image, audio and video for supported architectures.

## Memory and hardware behavior

- GGUF memory mapping (`mmap`) allows the operating system to page file-backed weights on demand; it does not mean a dense model can skip arbitrary layers and produce the same result.
- Dense models still need the relevant weights for each forward pass. Mixture-of-Experts models can activate selected experts per token; expert/cache behavior is architecture-specific.
- DCP should expose context/KV-cache sizing, KV-cache quantization, CPU thread count, GPU offload, mmap/mlock choices and memory budgets as explicit runtime controls, with safe defaults and measured hardware capabilities.
- File-backed paging can make models larger than RAM technically loadable but may be extremely slow under SSD pressure. DCP must estimate memory and disk needs before starting a model and avoid claiming that mmap removes the RAM requirement.
- CPU backend selection must be capability-safe. The x86 CPU-variant build should include a baseline x64 path plus SSE4.2/AVX/AVX2 and newer variants where supported; runtime dispatch must never execute unsupported instructions. ARM64 requires a separate native build. Optional GPU backends (Metal, CUDA, Vulkan, HIP, SYCL, OpenCL, etc.) are separate target-specific builds and must not be assumed present on every device.

## Required runtime tools

The native build should provide, where enabled by the platform/build configuration:

- `llama-server`, `llama-cli`, `llama-completion`
- `llama-quantize`, `llama-imatrix`, `llama-perplexity`, `llama-bench`
- `llama-gguf`, `llama-gguf-hash`, `llama-gguf-split`
- `llama-export-lora`, `llama-finetune`
- multimodal CLI tools such as `llama-mtmd-cli` and architecture-specific wrappers
- upstream Python conversion scripts and their pinned/declared requirements

## UI and process lifecycle

DCP owns the `llama-server` child process and records its executable, PID, model, port and log path. On stop/exit, DCP must stop only the process tree it created, wait for exit, verify the listener is gone, and then release the DCP-owned state. Never kill a process merely because it uses a familiar executable name or port. The main DCP chat consumes the OpenAI-compatible API; it does not depend on the upstream chat UI.

# DCP Models

All DCP-managed model assets live here, outside `platform/` and inside the DCP application root.

Per operating system: `gguf/`, `raw/`, `converted/`, `quantized/`, `adapters/`, `datasets/`, `checkpoints/`, `exports/`, `cache/huggingface/`, and `staging/`.

DCP imports by copying and verifying hashes. It must not delete original user files. Keep raw source weights after conversion/quantization unless the user explicitly requests otherwise.

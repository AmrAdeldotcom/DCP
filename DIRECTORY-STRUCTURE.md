# DCP application-root directory structure

The repository root is also the layout of an installed desktop DCP application. `Platform` is deliberately kept as the PHP web/MVC application so it can later be deployed independently to shared hosting (the Version 2 hosting architecture). Do not place native engines, build artifacts, installers, models or desktop wrappers inside `Platform`.

```text
DCP/
├── DCP.app / Run-DCP.command / Run-DCP.sh / Run-DCP.bat   # launch shortcuts
├── Platform/                                             # PHP web application only
│   ├── app/                                               # MVC, services, chat memory
│   ├── public/                                            # web entry point/assets
│   ├── routes/ config/ bootstrap/ plugins/ locales/       # PHP app modules
│   └── UserData/<OS>/                                     # SQLite DB, user files, keys, logs, chat memory
├── llama.cpp/                                             # upstream source, conversion, quantization, examples
├── dcp-env/                                               # managed PHP and native runtime dependencies
├── Models/<OS>/{gguf,raw,converted,quantized,adapters,datasets,checkpoints,exports,cache,staging}
├── Installers/                                            # OS prerequisites and optional agents/engines
├── launchers/wrappers/                                    # native macOS/Windows/Linux shells and build source
├── dist/                                                  # generated platform packages/build output only
├── scripts/                                               # root-level convenience launch/build commands
└── archive/                                               # retained legacy data and old release artifacts
```

**Data boundary:** SQLite databases, chat memory, user files, encryption keys and logs remain under `Platform/UserData/<OS>/`. Model weights and model tooling outputs live under the root `Models/<OS>/` tree. The app root is the boundary that makes desktop DCP self-contained; `Platform/` alone remains the PHP application and is not expected to host the desktop engine.

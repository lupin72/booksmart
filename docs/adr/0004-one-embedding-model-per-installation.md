# One embedding model per installation

pgvector columns have a fixed dimension, so an installation uses exactly one embedding model (Ollama or an OpenAI-compatible provider), chosen in configuration; on the SaaS the platform picks it, not the Workspace. Each vector stores the model that produced it, and `booksmart:reembed` recomputes stale vectors after a model change. Per-Workspace models (one table per model) were rejected as not worth the complexity.

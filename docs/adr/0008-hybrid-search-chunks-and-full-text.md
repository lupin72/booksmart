# Hybrid search over Chunks plus Postgres full-text

Search combines pgvector similarity over Chunk embeddings (~500 tokens each) and a summary embedding with PostgreSQL full-text search (`tsvector`), merging the two rankings. One embedding per Bookmark was rejected because it cannot find a passage inside a long transcript or PDF. Pure vector search was rejected because it misses exact terms (names, acronyms, code).

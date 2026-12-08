# Single-database tenancy, scoped by Workspace

All tenants share one PostgreSQL database; every tenant-owned row carries a `workspace_id`. Schema-per-tenant and database-per-tenant were rejected: they complicate pgvector indexes, migrations and cross-tenant operations without a compliance need. The domain only sees a `WorkspaceId`. Because one missing filter leaks data, every tenant-owned read path is covered by a test that tries to reach another Workspace's data.

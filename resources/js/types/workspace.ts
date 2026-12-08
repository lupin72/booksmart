export type WorkspaceRole = 'owner' | 'member';

export type WorkspaceSummary = {
    id: string;
    name: string;
    role: WorkspaceRole;
    current: boolean;
};

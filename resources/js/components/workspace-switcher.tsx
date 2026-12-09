import { router, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { update } from '@/routes/current-workspace';
import type { WorkspaceSummary } from '@/types';

export function WorkspaceSwitcher() {
    const { workspaces, currentWorkspace } = usePage().props;

    if (!currentWorkspace) {
        return null;
    }

    const switchTo = (workspace: WorkspaceSummary) => {
        if (workspace.current) {
            return;
        }

        router.put(update.url(), { workspace: workspace.id });
    };

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            className="data-[state=open]:bg-sidebar-accent"
                            data-test="workspace-switcher"
                        >
                            <span className="truncate font-medium">
                                {currentWorkspace.name}
                            </span>
                            <ChevronsUpDown className="ml-auto size-4" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                        align="start"
                    >
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            Workspaces
                        </DropdownMenuLabel>
                        {workspaces.map((workspace) => (
                            <DropdownMenuItem
                                key={workspace.id}
                                onSelect={() => switchTo(workspace)}
                                className="cursor-pointer"
                            >
                                <span className="truncate">
                                    {workspace.name}
                                </span>
                                <span className="ml-auto text-xs text-muted-foreground capitalize">
                                    {workspace.role}
                                </span>
                                {workspace.current && (
                                    <Check className="size-4" />
                                )}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}

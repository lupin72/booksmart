import { Form, Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update as updateEnabled } from '@/routes/plugins/enabled';
import { update as updateSettings } from '@/routes/plugins/settings';

type PluginSetting = {
    key: string;
    label: string;
    help: string;
    secret: boolean;
    configured: boolean;
    value: string | null;
};

type PluginExport = {
    name: string;
    url: string;
};

type Plugin = {
    id: string;
    name: string;
    description: string;
    available: boolean;
    enabled: boolean;
    settings: PluginSetting[];
    exports: PluginExport[];
};

export default function Plugins({ plugins }: { plugins: Plugin[] }) {
    const toggle = (plugin: Plugin) => {
        router.put(
            updateEnabled.url(plugin.id),
            { enabled: !plugin.enabled },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Plugins" />

            <h1 className="sr-only">Plugins</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Plugins"
                    description="Plugins installed on this Booksmart. Enable the ones this Workspace uses; their settings are stored encrypted."
                />

                {plugins.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        No Plugins are installed.
                    </p>
                )}

                <ul className="divide-y rounded-md border" data-test="plugins">
                    {plugins.map((plugin) => (
                        <li
                            key={plugin.id}
                            className="space-y-3 p-4"
                            data-test={`plugin-${plugin.id}`}
                        >
                            <div className="flex items-center gap-4">
                                <div className="min-w-0 flex-1">
                                    <p className="text-sm font-medium">
                                        {plugin.name}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {plugin.description}
                                    </p>
                                    {!plugin.available && (
                                        <p className="text-xs text-muted-foreground">
                                            Not available on this installation.
                                        </p>
                                    )}
                                </div>
                                <Button
                                    variant={
                                        plugin.enabled ? 'outline' : 'default'
                                    }
                                    size="sm"
                                    disabled={
                                        !plugin.enabled && !plugin.available
                                    }
                                    onClick={() => toggle(plugin)}
                                >
                                    {plugin.enabled ? 'Disable' : 'Enable'}
                                </Button>
                            </div>

                            {plugin.exports.length > 0 && (
                                <div className="flex flex-wrap gap-2">
                                    {plugin.exports.map((pluginExport) => (
                                        <Button
                                            key={pluginExport.url}
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a href={pluginExport.url} download>
                                                Download {pluginExport.name}
                                            </a>
                                        </Button>
                                    ))}
                                </div>
                            )}

                            {plugin.settings.length > 0 && (
                                <Form
                                    {...updateSettings.form(plugin.id)}
                                    options={{ preserveScroll: true }}
                                    className="space-y-3"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            {plugin.settings.map((setting) => (
                                                <div
                                                    key={setting.key}
                                                    className="grid gap-1"
                                                >
                                                    <Label
                                                        htmlFor={`${plugin.id}-${setting.key}`}
                                                    >
                                                        {setting.label}
                                                    </Label>
                                                    <Input
                                                        id={`${plugin.id}-${setting.key}`}
                                                        name={`settings[${setting.key}]`}
                                                        type={
                                                            setting.secret
                                                                ? 'password'
                                                                : 'text'
                                                        }
                                                        autoComplete="off"
                                                        defaultValue={
                                                            setting.value ?? ''
                                                        }
                                                        placeholder={
                                                            setting.secret &&
                                                            setting.configured
                                                                ? 'Saved; type a new value to replace it'
                                                                : ''
                                                        }
                                                    />
                                                    {setting.secret &&
                                                        setting.configured && (
                                                            <label className="flex items-center gap-2 text-xs">
                                                                <input
                                                                    type="checkbox"
                                                                    name="remove[]"
                                                                    value={
                                                                        setting.key
                                                                    }
                                                                />
                                                                Remove the saved{' '}
                                                                {setting.label}
                                                            </label>
                                                        )}
                                                    {setting.help !== '' && (
                                                        <p className="text-xs text-muted-foreground">
                                                            {setting.help}
                                                        </p>
                                                    )}
                                                    <InputError
                                                        message={
                                                            errors[
                                                                `settings.${setting.key}`
                                                            ]
                                                        }
                                                    />
                                                </div>
                                            ))}
                                            <Button
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Save settings
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

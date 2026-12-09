/**
 * Where the browser connects to Reverb for live updates (shared page prop;
 * null when the installation does not broadcast).
 */
export type Broadcasting = {
    key: string;
    host: string;
    port: number;
    scheme: string;
};

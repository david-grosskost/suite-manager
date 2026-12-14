// Bootstrap 5.3 ships no TypeScript types: only what the suite-manager uses.
declare module 'bootstrap' {
    export class Tooltip {
        constructor(
            element: Element,
            options?: {
                title?: string;
                trigger?: string;
                placement?: string;
                animation?: boolean;
            },
        );
        hide(): void;
        dispose(): void;
    }
}

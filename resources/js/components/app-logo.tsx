import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center rounded-md border border-sidebar-border bg-white text-sidebar-primary-foreground">
                <AppLogoIcon className="size-5 fill-current text-sky-950 dark:text-white" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-none font-semibold">Sychar Suppliers</span>
            </div>
        </>
    );
}

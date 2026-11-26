<style>
    .public-menu-toolbar { position: sticky; top: 80px; z-index: 40; height: 72px; }
    .public-menu-categories { position: sticky; top: 152px; z-index: 30; }
    .public-menu-category { scroll-margin-top: 224px; }
    .allergen-menu-link {
        display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0;
        min-height: 44px; padding: 10px 14px; border: 1px solid #d1d5db;
        border-radius: 999px; background: #fff; color: #374151; font-size: .875rem; font-weight: 600;
    }
    .allergen-menu-link:hover { border-color: var(--primary-color); background: #f9fafb; }
    .allergen-product-link {
        display: inline-flex; align-items: center; min-height: 44px;
        color: #4b5563; font-size: .875rem; text-decoration: underline; text-underline-offset: 3px;
    }
    [data-allergen-trigger]:focus-visible, .allergen-close:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; }
    .allergen-information { font-size: 1rem; line-height: 1.65; color: #374151; }
    .allergen-information h2 { margin: 0 0 24px; color: #111827; font-size: 1.375rem; font-weight: 700; line-height: 1.35; }
    .allergen-information p { margin: 16px 0; }
    .allergen-information ol { list-style: decimal; padding-left: 26px; margin: 20px 0; }
    .allergen-information li { padding-left: 4px; margin: 8px 0; }
    .allergen-information .allergen-guidance { padding: 16px; background: #f3f4f6; border-radius: 12px; font-weight: 600; }
    .allergen-dialog:not([open]) { display: none; }
    .allergen-dialog {
        width: min(720px, calc(100% - 32px)); max-width: none;
        max-height: calc(100vh - 48px); max-height: calc(100dvh - 48px);
        padding: 0; border: 0; border-radius: 20px; background: #fff;
        color: #374151; box-shadow: 0 24px 80px rgb(0 0 0 / .25); overflow: hidden;
    }
    .allergen-dialog::backdrop { background: rgb(17 24 39 / .65); }
    .allergen-dialog-panel { display: flex; flex-direction: column; max-height: calc(100vh - 48px); max-height: calc(100dvh - 48px); }
    .allergen-dialog-header { display: flex; justify-content: flex-end; flex-shrink: 0; padding: 12px 20px; border-bottom: 1px solid #f3f4f6; }
    .allergen-close { min-height: 44px; padding: 8px 14px; border-radius: 12px; background: #f3f4f6; color: #374151; font-size: .875rem; font-weight: 600; cursor: pointer; }
    .allergen-close span { margin-left: 8px; font-size: 1.25rem; }
    .allergen-dialog-content { overflow-y: auto; overscroll-behavior: contain; min-height: 0; padding: 24px; }
    .allergen-dialog .allergen-information:focus { outline: none; }
    html.allergen-dialog-open, .allergen-dialog-open body { overflow: hidden; }
    @media (max-width: 640px) {
        .allergen-menu-link { padding: 10px 12px; }
        .allergen-dialog { width: 100%; max-height: 90vh; max-height: 90dvh; margin: auto 0 0; border-radius: 20px 20px 0 0; }
        .allergen-dialog-panel { max-height: 90vh; max-height: 90dvh; }
        .allergen-dialog-header { padding: 8px 16px; }
        .allergen-dialog-content { padding: 20px 20px max(20px, env(safe-area-inset-bottom)); }
        .allergen-information h2 { font-size: 1.25rem; }
    }
    @media print { .public-menu-toolbar { display: none; } }
</style>

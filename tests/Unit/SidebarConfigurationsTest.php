<?php

test('app sidebar renders main, settings, and admin navigation sections', function () {
    $sidebar = file_get_contents(__DIR__.'/../../resources/js/components/app-sidebar.tsx');
    $navMain = file_get_contents(__DIR__.'/../../resources/js/components/nav-main.tsx');
    $routes = file_get_contents(__DIR__.'/../../routes/web.php');

    expect($sidebar)
        ->toContain('const mainNavItems: NavItem[] = [')
        ->toContain('const settingsNavItems: NavItem[] = [')
        ->toContain('const adminNavItems: NavItem[] = [')
        ->toContain("title: 'Templates'")
        ->toContain("title: 'Invoice Templates'")
        ->toContain("title: 'Quotation Templates'")
        ->toContain("href: '/settings/quotation-templates'")
        // The admin rail is only shown on /admin pages, so it reads "Dashboard".
        ->toContain("title: 'Dashboard'")
        ->not->toContain("title: 'Admin Dashboard'")
        ->toContain("title: 'Users'")
        ->toContain("title: 'Plans'")
        ->toContain("href: '/admin/plans'")
        ->toContain("title: 'Payments'")
        ->toContain("title: 'Inquiries'")
        // One navigator takes every section, so drilling into a group replaces
        // the whole rail rather than unfolding inside one block.
        ->toContain('<NavMain sections={navSections} />')
        ->toContain("{ label: 'Menu', items: mainNavItems },")
        // Settings is a single pill now, so it labels itself rather than
        // heading a group of its own.
        ->toContain('{ items: settingsNavItems },')
        ->not->toContain("label: 'Settings'")
        ->toContain("{ label: 'Admin', items: adminNavItems }");

    expect($sidebar)
        // Menu and Settings are suppressed while viewing an /admin page.
        ->toContain('const navSections: NavSection[] = inAdminMode')
        ->toContain('{!inAdminMode && (')
        ->toContain('const isAdminPath = (url: string): boolean => {')
        ->toContain("path === '/admin' || path.startsWith('/admin/')")
        ->toContain('const inAdminMode = isAdmin && isAdminPath(page.url);')
        // Admin mode is per-page, so the tenant rail returns outside /admin.
        ->toContain("const canReturnToApp = subscription?.status === 'active';")
        ->toContain("[{ label: 'App', items: backToAppNavItems }]");

    expect($navMain)
        ->toContain('export function NavMain({ sections }: { sections: NavSection[] })')
        ->toContain('function NavPill({')
        ->toContain('{section.label}')
        // Drill-in, not fold-out: no collapsible primitives remain.
        ->not->toContain('<Collapsible');

    expect($routes)
        ->toContain("Route::get('/settings/quotation-templates', [InvoiceTemplateController::class, 'quotationIndex']);")
        ->toContain("Route::get('/settings/quotation-templates/create', [InvoiceTemplateController::class, 'quotationCreate']);")
        ->toContain("Route::post('/settings/quotation-templates', [InvoiceTemplateController::class, 'quotationStore']);");
});

test('every v1 document type is reachable from the Documents group and suppliers sit beside clients', function () {
    $sidebar = file_get_contents(__DIR__.'/../../resources/js/components/app-sidebar.tsx');

    expect($sidebar)
        ->toContain("title: 'Credit Notes'")
        ->toContain("href: '/credit-notes'")
        ->toContain("title: 'Delivery Notes'")
        ->toContain("href: '/delivery-notes'")
        ->toContain("title: 'Purchase Orders'")
        ->toContain("href: '/purchase-orders'")
        ->toContain("title: 'Suppliers'")
        ->toContain("href: '/suppliers'")
        // The icons the entries render with have to be imported to compile.
        ->toContain('FileMinus,')
        ->toContain('Truck,')
        ->toContain('ShoppingCart,')
        ->toContain('Factory,');

    // Substring assertions cannot express nesting, so slice the Documents group
    // out of the file and assert against that region alone: the array the
    // Documents pill opens into.
    $documentsGroup = documentsNavGroup($sidebar);

    expect($sidebar)->toMatch(
        "/title: 'Documents',\s*href: '#',\s*icon: Files,\s*items: documentNavItems,/"
    );

    expect($documentsGroup)
        ->toContain("href: '/invoices'")
        ->toContain("href: '/quotations'")
        ->toContain("href: '/credit-notes'")
        ->toContain("href: '/delivery-notes'")
        // Purchase orders stay in the document register rather than splitting
        // off into a purchasing section - see the group's own comment.
        ->toContain("href: '/purchase-orders'")
        // Clients and suppliers are entity lists, not documents. Both stay at
        // the top level so neither costs an extra click the other does not.
        ->not->toContain("href: '/suppliers'")
        ->not->toContain("href: '/clients'");

    // Suppliers immediately follows clients, so the two lists read as a pair.
    expect($sidebar)->toMatch(
        '/href: \'\/clients\',.*?href: \'\/suppliers\',/s'
    );
});

test('settings collapse behind a single dropdown row instead of a permanent block', function () {
    $sidebar = file_get_contents(__DIR__.'/../../resources/js/components/app-sidebar.tsx');

    expect($sidebar)
        // The icon the row renders with has to be imported to compile.
        ->toContain('Settings,')
        // One entry, and everything else hangs off its `items`. `href: '#'` so
        // the row only ever toggles - it has no page of its own to visit.
        ->toMatch(
            '/const settingsNavItems: NavItem\[\] = \[\s*\{\s*'
            ."title: 'Settings',\s*href: '#',\s*icon: Settings,\s*items: \[/"
        );

    $settingsGroup = settingsNavGroup($sidebar);

    expect($settingsGroup)
        ->toContain("href: '/settings/invoice-templates'")
        ->toContain("href: '/settings/quotation-templates'")
        ->toContain("href: '/settings/currencies'")
        ->toContain("href: '/subscription'")
        ->toContain('href: editAppearance()')
        ->toContain('href: editProfile()');

    // Landing on a settings page has to open the rail at that level, or the
    // active pill would be hidden behind the group that holds it.
    expect(file_get_contents(__DIR__.'/../../resources/js/components/nav-main.tsx'))
        ->toContain('const activeTrail = (items: NavItem[], currentPath: string): NavItem[] => {')
        ->toContain('activeTrail(');
});

test('drilling into a group slides the level in and respects reduced motion', function () {
    $navMain = file_get_contents(__DIR__.'/../../resources/js/components/nav-main.tsx');

    expect($navMain)
        // Forward slides in from the right, back from the left, so the motion
        // says which way the user went.
        ->toContain("direction === 'forward' && 'slide-in-from-right-6'")
        ->toContain("direction === 'back' && 'slide-in-from-left-6'")
        // A fresh page load opens at its level without animating.
        ->toContain("direction && 'duration-200 ease-out animate-in fade-in-0'")
        ->toContain('motion-reduce:animate-none')
        // Without this the incoming level spills past the panel as it slides.
        ->toContain('<SidebarGroup className="overflow-hidden')
        // Each level states its way back.
        ->toContain('aria-label={`Back to ${parentTitle}`}');
});

/** The `settingsNavItems` array, from its declaration to the next one. */
function settingsNavGroup(string $sidebar): string
{
    $start = strpos($sidebar, 'const settingsNavItems');
    $end = strpos($sidebar, 'const adminNavItems', $start);

    expect($start)->not->toBeFalse();
    expect($end)->not->toBeFalse();

    return substr($sidebar, $start, $end - $start);
}

/**
 * The `documentNavItems` array the Documents group opens into, from its
 * declaration to `mainNavItems`, which then refers to it by name.
 */
function documentsNavGroup(string $sidebar): string
{
    $start = strpos($sidebar, 'export const documentNavItems');
    $end = strpos($sidebar, 'const mainNavItems', $start);

    expect($start)->not->toBeFalse();
    expect($end)->not->toBeFalse();

    return substr($sidebar, $start, $end - $start);
}

test('company and currency switchers live in the left rail, detached from the nav links', function () {
    $sidebar = file_get_contents(__DIR__.'/../../resources/js/components/app-sidebar.tsx');
    $switchers = file_get_contents(__DIR__.'/../../resources/js/components/workspace-switchers.tsx');

    expect($sidebar)
        ->toContain("import { WorkspaceSwitchers } from '@/components/workspace-switchers';")
        ->toContain('<WorkspaceSwitchers')
        ->toMatch('/\{!inAdminMode && \(\s*<WorkspaceSwitchers/')
        // The rail is a transparent column; each block carries its own panel.
        ->toContain('[&>[data-sidebar=sidebar]]:bg-transparent')
        ->toContain('const panelClass = cn(');

    expect($switchers)
        ->toContain("'/companies/switch'")
        ->toContain("'/currencies/switch'")
        // Hand-rolled dropdowns rather than the shadcn menu primitives.
        ->toContain("import { FloatingMenu, menuRowClass } from '@/components/floating-menu';")
        ->not->toContain('@/components/ui/dropdown-menu')
        ->not->toContain('@/components/ui/button');
});

test('the top bar is a detached card holding only navigation context and the user menu', function () {
    $header = file_get_contents(__DIR__.'/../../resources/js/components/app-sidebar-header.tsx');
    $userMenu = file_get_contents(__DIR__.'/../../resources/js/components/user-menu.tsx');

    expect($header)
        ->toContain('<Breadcrumbs breadcrumbs={breadcrumbs} />')
        ->toContain('<UserMenu user={authUser} />')
        // The switchers moved to the left rail.
        ->not->toContain('/companies/switch')
        ->not->toContain('/currencies/switch')
        ->not->toContain('@/components/ui/dropdown-menu');

    expect($userMenu)
        ->toContain('<FloatingMenu')
        ->toContain('data-test="logout-button"')
        ->toContain('href={edit()}')
        ->not->toContain('@/components/ui/dropdown-menu');
});

test('settings layout gathers the account and sign-in links while configuration stays in the app sidebar', function () {
    $settingsLayout = file_get_contents(__DIR__.'/../../resources/js/layouts/settings/layout.tsx');
    $sidebar = file_get_contents(__DIR__.'/../../resources/js/components/app-sidebar.tsx');

    expect($settingsLayout)
        ->toContain("title: 'Profile'")
        ->toContain("title: 'Password'")
        // Both sign-in methods now live under the profile section.
        ->toContain("title: 'Two-factor auth'")
        ->toContain("title: 'Passkeys'")
        ->toContain("href: '/settings/passkeys'")
        ->toContain("import { show as showTwoFactor } from '@/routes/two-factor';")
        ->not->toContain("title: 'Appearance'")
        ->not->toContain("title: 'Currencies'")
        ->not->toContain("title: 'Invoice Templates'");

    expect($settingsLayout)
        // The active row is resolved from the Inertia page so it survives SSR.
        ->toContain("const currentPath = usePage().url.split('?')[0];")
        ->not->toContain('window.location.pathname');

    expect($sidebar)
        // The rail links to the hub instead of repeating what it contains.
        ->toContain("title: 'Profile & Security'")
        ->toContain('href: editProfile()')
        ->not->toContain("title: 'Two-Factor Auth'")
        ->not->toContain("title: 'Passkeys'");
});

test('the account settings pages are built from the dashboard panel primitives', function () {
    $pages = [
        'two-factor' => file_get_contents(__DIR__.'/../../resources/js/pages/settings/two-factor.tsx'),
        'passkeys' => file_get_contents(__DIR__.'/../../resources/js/pages/settings/passkeys.tsx'),
        'profile' => file_get_contents(__DIR__.'/../../resources/js/pages/settings/profile.tsx'),
        'password' => file_get_contents(__DIR__.'/../../resources/js/pages/settings/password.tsx'),
    ];

    foreach ($pages as $name => $page) {
        expect($page)
            ->toContain("from '@/components/dashboard/primitives'")
            ->toContain('<Panel>')
            ->toContain('<PanelHeader')
            // Borderless panels replace the bordered shadcn card and button.
            ->not->toContain('@/components/ui/card')
            ->not->toContain('@/components/ui/button')
            ->not->toContain('@/components/heading-small');
    }

    expect($pages['two-factor'])
        ->toContain('<StatePill enabled={twoFactorEnabled} />')
        ->toContain('Enable 2FA')
        ->toContain('Turn off');

    expect($pages['passkeys'])
        ->toContain('data-test="add-passkey-button"')
        ->toContain('<EmptyState');

    // The recovery codes block sits inside the 2FA panel, so it is a tinted
    // tile rather than a second card.
    expect(file_get_contents(__DIR__.'/../../resources/js/components/two-factor-recovery-codes.tsx'))
        ->toContain('<SoftTile')
        ->not->toContain('@/components/ui/card');
});

test('the admin section drops the w-9/10 shell and the content cap so it runs full width', function () {
    $root = __DIR__.'/../../resources/js';
    $layout = file_get_contents($root.'/layouts/app/app-sidebar-layout.tsx');

    // One decision, made from the same path test that switches the rail into
    // admin mode, then handed to every piece of the shell.
    expect($layout)
        ->toContain("import { AppSidebar, isAdminPath } from '@/components/app-sidebar';")
        ->toContain('const fullWidth = isAdminPath(usePage().url);')
        ->toContain('<AppShell variant="sidebar" fullWidth={fullWidth}>')
        ->toContain('<AppSidebar fullWidth={fullWidth} />')
        ->toContain('fullWidth={fullWidth}')
        ->toContain("!fullWidth && 'max-w-[1400px]'");

    expect(file_get_contents($root.'/components/app-sidebar.tsx'))
        ->toContain('export const isAdminPath = (url: string): boolean => {')
        ->toContain("!fullWidth && 'md:left-[5%]'");

    expect(file_get_contents($root.'/components/app-shell.tsx'))
        ->toContain("!fullWidth && 'md:mx-auto md:w-9/10'");

    // The header repeats the content column's cap so the card edges line up.
    expect(file_get_contents($root.'/components/app-sidebar-header.tsx'))
        ->toContain("!fullWidth && 'max-w-[1400px]'");

    foreach (glob($root.'/pages/admin/{*.tsx,*/*.tsx}', GLOB_BRACE) as $page) {
        expect(file_get_contents($page))->not->toContain('max-w-[1400px]');
    }
});

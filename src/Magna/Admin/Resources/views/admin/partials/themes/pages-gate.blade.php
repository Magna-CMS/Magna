{{-- Shown by ThemesPage instead of the theme list while Magna Pages is not
     enabled (RequiresMagnaPages). The install runs through the Plugins page's
     own queue; the poll reloads the page when it ends. --}}
<div class="max-w-2xl mx-auto mt-8 bg-white dark:bg-gray-900/60 rounded-xl border border-gray-200 dark:border-white/10 p-8 text-center">
    <svg class="w-10 h-10 mx-auto text-primary-600 dark:text-primary-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4.098 19.902a3.75 3.75 0 005.304 0l6.401-6.402M6.75 21A3.75 3.75 0 013 17.25V4.125C3 3.504 3.504 3 4.125 3h5.25c.621 0 1.125.504 1.125 1.125v4.072M6.75 21a3.75 3.75 0 003.75-3.75V8.197M6.75 21h13.125c.621 0 1.125-.504 1.125-1.125v-5.25c0-.621-.504-1.125-1.125-1.125h-4.072M10.5 8.197l2.88-2.88c.438-.439 1.15-.439 1.59 0l3.712 3.713c.44.44.44 1.152 0 1.59l-2.879 2.88M6.75 17.25h.008v.008H6.75v-.008z"/></svg>

    <h1 class="mt-4 text-2xl font-bold text-gray-900 dark:text-white">Themes need Magna Pages</h1>
    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
        A theme renders your site's pages, menus and demo content through the Magna Pages plugin.
        Without it, there is nothing for a theme to show.
    </p>

    <div class="mt-6">
        @if ($this->pagesState === 'disabled')
            <p class="text-sm text-gray-700 dark:text-gray-300">Magna Pages is installed but switched off.</p>
            <a href="{{ \Magna\Admin\Pages\PluginsPage::getUrl() }}" class="mt-3 inline-flex items-center px-4 py-2 rounded-lg bg-primary-600 text-sm font-semibold text-white hover:bg-primary-500">Enable it on the Plugins page</a>
        @elseif ($this->pagesInstalling())
            @include('magna::admin.partials.plugins.install-queue', [
                'installQueue' => [\Magna\Admin\Pages\ThemesPage::PAGES_PACKAGE],
                'installProgress' => $this->pagesInstallProgress(),
            ])
        @else
            @can('plugins.manage')
                {{ $this->installPagesAction }}
                @unless ($this->pagesListed)
                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        The marketplace could not be reached, so Magna Pages cannot be installed right now. Check this site's internet connection and reload.
                    </p>
                @endunless
            @else
                <p class="text-sm text-gray-700 dark:text-gray-300">Ask an administrator who can manage plugins to install Magna Pages.</p>
            @endcan
        @endif
    </div>
</div>

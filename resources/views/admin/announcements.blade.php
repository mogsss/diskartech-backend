<x-admin-layout>
    @push('header-title') Announcements @endpush

    <div x-data="{ title: '', message: '', category: 'General announcement' }" class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-lg font-bold tracking-tight text-slate-900">Keep your community informed</h3>
                <p class="mt-1 text-sm text-slate-500">Prepare important updates for students, employers, and households.</p>
            </div>
            <span class="inline-flex items-center gap-2 rounded-full border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-500" aria-hidden="true"></span>
                Preview only
            </span>
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <section aria-labelledby="compose-heading" class="min-w-0 rounded-2xl border border-stone-200/80 bg-white shadow-sm">
                <div class="border-b border-stone-100 p-5 sm:p-6">
                    <h4 id="compose-heading" class="text-sm font-bold text-slate-900">Create announcement</h4>
                    <p class="mt-1 text-xs leading-5 text-slate-500">Share news, service updates, or a scheduled maintenance advisory.</p>
                </div>
                <div class="space-y-5 p-5 sm:p-6">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="announcement-category" class="mb-2 block text-xs font-semibold text-slate-600">Announcement type</label>
                            <select id="announcement-category" x-model="category" class="min-h-[44px] w-full rounded-xl border border-stone-200 bg-stone-50 px-3 text-sm text-slate-700 focus:outline-red-700">
                                <option>General announcement</option>
                                <option>Service update</option>
                                <option>Maintenance advisory</option>
                            </select>
                        </div>
                        <div>
                            <p id="audience-label" class="mb-2 text-xs font-semibold text-slate-600">Audience</p>
                            <div aria-labelledby="audience-label" class="flex min-h-[44px] items-center gap-2 rounded-xl border border-stone-200 bg-stone-50 px-3 text-sm text-slate-700">
                                <svg class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2m20 0v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                                All users
                            </div>
                        </div>
                    </div>
                    <div>
                        <label for="announcement-title" class="mb-2 block text-xs font-semibold text-slate-600">Title</label>
                        <input id="announcement-title" type="text" x-model="title" maxlength="100" placeholder="e.g. Scheduled maintenance this Sunday" class="min-h-[44px] w-full rounded-xl border border-stone-200 bg-stone-50 px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-red-700">
                        <p class="mt-1.5 text-right text-xs tabular-nums text-slate-400"><span x-text="title.length">0</span>/100</p>
                    </div>
                    <div>
                        <label for="announcement-message" class="mb-2 block text-xs font-semibold text-slate-600">Message</label>
                        <textarea id="announcement-message" x-model="message" maxlength="1000" rows="7" placeholder="Write your announcement. Include what users need to know and any important dates or next steps." class="w-full resize-y rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm leading-6 text-slate-900 placeholder:text-slate-400 focus:outline-red-700"></textarea>
                        <p class="mt-1.5 text-right text-xs tabular-nums text-slate-400"><span x-text="message.length">0</span>/1,000</p>
                    </div>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-4">
                        <p class="text-xs font-semibold text-slate-700">Announcement delivery</p>
                        <p id="delivery-note" class="mt-1 text-xs leading-5 text-slate-500">Publishing and user notifications are not available yet. You can compose and preview here; your text is not saved.</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-stone-100 p-5 sm:px-6">
                    <button type="button" @click="title = ''; message = ''; category = 'General announcement'" :disabled="!title && !message && category === 'General announcement'" class="min-h-[44px] rounded-xl border border-stone-200 bg-white px-4 text-xs font-semibold text-slate-600 transition hover:bg-stone-50 focus-visible:outline-red-700 disabled:cursor-not-allowed disabled:opacity-50">Clear</button>
                    <button type="button" disabled aria-describedby="delivery-note" class="min-h-[44px] cursor-not-allowed rounded-xl bg-red-700 px-5 text-xs font-semibold text-white opacity-50">Publish announcement</button>
                </div>
            </section>

            <aside aria-labelledby="preview-heading" class="min-w-0 space-y-4">
                <section class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between gap-3">
                        <h4 id="preview-heading" class="text-sm font-bold text-slate-900">Notification preview</h4>
                        <span class="text-xs font-medium text-slate-400">Example</span>
                    </div>
                    <p class="mt-1 text-xs leading-5 text-slate-500">A quick look at your announcement content.</p>
                    <div class="mt-5 rounded-2xl border border-stone-200 bg-stone-50 p-4">
                        <div class="mb-4 flex items-center gap-2.5">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700">
                                <svg class="h-5 w-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m3 11 18-6v14L3 14v-3zm3 4 2 6h3l-2-5M21 5v14"/></svg>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-900">DiskarTech</p>
                                <p class="text-[11px] text-slate-500">Announcement</p>
                            </div>
                        </div>
                        <span class="inline-block max-w-full break-words rounded-lg border border-red-100 bg-red-50 px-2 py-1 text-[11px] font-semibold text-red-700" x-text="category">General announcement</span>
                        <h5 class="mt-3 break-words text-sm font-bold leading-6 text-slate-900" x-text="title.trim() || 'Your announcement title'">Your announcement title</h5>
                        <p class="mt-1 whitespace-pre-wrap break-words text-xs leading-6 text-slate-600" x-text="message.trim() || 'Your message will appear here as you type.'">Your message will appear here as you type.</p>
                        <p class="mt-4 border-t border-stone-200 pt-3 text-[11px] font-medium text-slate-500">Audience: All users</p>
                    </div>
                </section>
                <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm">
                    <h4 class="text-xs font-bold text-slate-700">Before you publish</h4>
                    <p class="mt-2 text-xs leading-6 text-slate-500">Keep the title short and the message clear. For maintenance advisories, include the date, time, and affected services.</p>
                </div>
            </aside>
        </div>

        <section aria-labelledby="recent-heading" class="rounded-2xl border border-stone-200/80 bg-white shadow-sm">
            <div class="border-b border-stone-100 px-5 py-4 sm:px-6">
                <h4 id="recent-heading" class="text-sm font-bold text-slate-900">Announcement history</h4>
            </div>
            <div class="px-5 py-10 text-center">
                <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-stone-100 text-slate-400">
                    <svg class="h-5 w-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7h8m-8 5h8m-8 5h5M5 3h14a1 1 0 011 1v16a1 1 0 01-1 1H5a1 1 0 01-1-1V4a1 1 0 011-1z"/></svg>
                </div>
                <p class="mt-3 text-sm font-semibold text-slate-700">No announcement history to display</p>
                <p class="mx-auto mt-1 max-w-sm text-xs leading-6 text-slate-500">Published announcements will appear here once publishing is available.</p>
            </div>
        </section>
    </div>
</x-admin-layout>

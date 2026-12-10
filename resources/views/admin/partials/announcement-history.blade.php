@forelse($announcements as $announcement)
    <article class="border-b border-stone-100 px-5 py-5 last:border-0 sm:px-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="rounded-lg border border-red-100 bg-red-50 px-2 py-1 text-[11px] font-semibold text-red-700">{{ $announcement->category }}</span>
            <time datetime="{{ $announcement->created_at->toIso8601String() }}" class="text-xs text-slate-500">{{ $announcement->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }} PHT</time>
        </div>
        <h5 class="mt-3 break-words text-sm font-bold text-slate-900">{{ $announcement->title }}</h5>
        <p class="mt-1 whitespace-pre-wrap break-words text-xs leading-6 text-slate-600">{{ $announcement->message }}</p>
        <p class="mt-3 text-[11px] font-medium text-slate-500">Published · All users</p>
    </article>
@empty
    <div class="px-5 py-10 text-center">
        <p class="text-sm font-semibold text-slate-700">No announcements yet</p>
        <p class="mt-1 text-xs leading-6 text-slate-500">Published announcements will appear here.</p>
    </div>
@endforelse
@if($announcements->hasPages())
    <div class="border-t border-stone-100 p-5 sm:px-6">{{ $announcements->links() }}</div>
@endif

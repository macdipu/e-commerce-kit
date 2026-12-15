@php use App\Domain\Content\Models\Page; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Pages</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.content.pages.create') }}" wire:navigate class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> New page</a></div></div>

    <section class="card" style="overflow:hidden">
        @if ($pages->isEmpty())
            <div class="empty"><x-icon name="document" class="i-lg" /><p>No pages yet. Press <b>New page</b> to write your first one.</p></div>
        @else
            <div class="scroll-x">
                <table class="tbl" style="min-width:640px">
                    <thead><tr><th scope="col" style="width:38%">Page</th><th scope="col" style="width:18%">Footer</th><th scope="col" style="width:12%">Status</th><th scope="col" style="width:12%">Updated</th><th scope="col" style="width:20%"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($pages as $page)
                            @php $edit = route('admin.content.pages.edit', $page->id); @endphp
                            <tr wire:key="pg-{{ $page->id }}">
                                <td><a href="{{ $edit }}" wire:navigate style="display:flex;align-items:center;gap:10px;min-width:0"><x-icon name="document" class="i" /><span style="min-width:0"><span class="v">{{ $page->title }}</span><br><span class="k">/pages/{{ $page->slug }}</span></span></a></td>
                                <td>{{ $page->footer_group ? (Page::FOOTER_GROUPS[$page->footer_group] ?? '').' column' : '—' }}</td>
                                <td><span class="chip {{ $page->is_published ? 'c-active' : 'c-draft' }}">{{ $page->is_published ? 'Live' : 'Draft' }}</span></td>
                                <td style="white-space:nowrap" title="{{ $page->updated_at?->format('d M Y, g:i a') }}">{{ $page->updated_at?->format('j M Y') }}</td>
                                <td style="white-space:nowrap"><div style="display:flex;align-items:center;justify-content:flex-end;gap:8px">
                                    <a href="{{ $edit }}" wire:navigate class="btn btn-ghost btn-sm"><x-icon name="pencil" class="i-sm" /> Edit</a>
                                    @if ($page->is_published)<a href="{{ route('pages.show', $page->slug) }}" target="_blank" rel="noopener" class="icon-btn icon-btn-sm" title="View in shop" aria-label="View {{ $page->title }} in shop"><x-icon name="external" class="i-sm" /></a>@endif
                                    <button type="button" wire:click="delete({{ $page->id }})" wire:confirm="Delete this page? Links to it will stop working." class="icon-btn icon-btn-sm" title="Delete" aria-label="Delete {{ $page->title }}"><x-icon name="trash" class="i-sm" /></button>
                                </div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($pages->hasPages())<div style="padding:12px 16px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$pages" noun="pages" one="page" /></div>@endif
        @endif
    </section>
</div>

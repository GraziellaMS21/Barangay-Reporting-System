@props(['columns', 'message' => 'No reports match your filters.'])

<tr>
    <td colspan="{{ $columns }}" class="table-empty text-center py-8 text-slate-500" data-label="">
        <i class="fa-regular fa-folder-open text-3xl mb-2 text-slate-400 block" aria-hidden="true"></i>
        <p class="text-sm font-medium">{{ $message }}</p>
    </td>
</tr>

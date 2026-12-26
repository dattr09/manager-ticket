@props(['ticket', 'do', 'title', 'submit' => 'Lưu', 'danger' => false, 'id' => null, 'size' => 'modal-lg'])
<x-modal :id="$id ?? 'm-'.$do" :title="$title" :action="route('tickets.run', [$ticket, $do])" :submit="$submit" :danger="$danger" :version="$ticket->version" :draft="$ticket->code.':'.($id ?? $do)" :size="$size">{{ $slot }}</x-modal>

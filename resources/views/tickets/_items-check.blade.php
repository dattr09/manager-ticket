<fieldset class="col-12"><legend class="form-label req fs-6">{{ $label }}</legend>
@foreach($ticket->items->where('status', '<>', 'withdrawn') as $i)
    @php($cid = 'c'.\Illuminate\Support\Str::random(6))
    <div class="form-check"><input class="form-check-input" type="checkbox" name="item_ids[]" value="{{ $i->id }}" id="{{ $cid }}" @checked($checked ?? false)><label class="form-check-label" for="{{ $cid }}">{{ $i->position }}. {{ $i->title }}</label></div>
@endforeach</fieldset>

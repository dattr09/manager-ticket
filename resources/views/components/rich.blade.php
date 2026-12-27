@props(['text'])
<div {{ $attributes->class('prose') }}>{{ linkify($text) }}</div>

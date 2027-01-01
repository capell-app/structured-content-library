@props([
    'container' => null,
    'containerKey' => null,
    'index' => null,
    'widget' => null,
])

<section {{ $attributes->class(['container mx-auto px-6']) }}>
    {{ $slot }}
</section>

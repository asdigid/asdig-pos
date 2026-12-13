<section>
    <h2>Staff accounts</h2>
    <p>{{ $userCount }}</p>
    <button type="button" wire:click="$refresh" wire:loading.attr="disabled">Refresh count</button>
</section>

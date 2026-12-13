@include('admin.feedback', ['statusKey' => 'staff_status'])
<section class="staff-section">
    <h2>Messages</h2>
    @forelse ($messages as $message)
        <article>
            <h3>{{ $message->title }}</h3>
            <p>{{ $message->details['body'] }}</p>
            @if (! $message->has_read)
                <form action="{{ route('staff.messages.read', $message) }}" method="post">
                    @csrf
                    <button type="submit">Mark as read</button>
                </form>
            @endif
        </article>
    @empty
        <p>No messages.</p>
    @endforelse
</section>

@if ($assignments->isNotEmpty())
    <section class="staff-section">
        <h2>Assigned work</h2>
        <ul>
            @foreach ($assignments as $assignment)
                <li>{{ $assignment->occurred_on }} · {{ $assignment->title }}</li>
            @endforeach
        </ul>
    </section>
@endif

<section class="staff-section">
    <h2>Access requests</h2>
    @if ($requests->isNotEmpty())
        <ul>
            @foreach ($requests as $request)
                <li>{{ $request->occurred_on }} · {{ $request->title }} · {{ Illuminate\Support\Str::headline($request->status) }}</li>
            @endforeach
        </ul>
    @endif
    @unless ($requests->contains('status', 'pending'))
        <form action="{{ route('staff.access.request') }}" method="post">
            @csrf
            <label for="staff-access-reason">Why do you need administrator access?</label>
            <textarea id="staff-access-reason" name="reason" required maxlength="2000" rows="3">{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
            <button type="submit">Request access</button>
        </form>
    @endunless
</section>

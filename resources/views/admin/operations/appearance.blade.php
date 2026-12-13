@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <div class="appearance-settings" data-appearance-settings>
        <nav class="appearance-tabs" aria-label="Theme sections">
            <a href="{{ route('admin.appearance') }}" @if ($area === 'admin') aria-current="page" @endif>Admin</a>
            <a href="{{ route('admin.appearance', ['area' => 'register']) }}" @if ($area === 'register') aria-current="page" @endif>Register</a>
        </nav>
        @php
            $label = $area === 'admin' ? 'Admin workspace' : 'Register';
            $mode = $values[$area.'_appearance'];
            $appliedTheme = $values[$area.'_theme'];
        @endphp
        <section class="inventory-panel appearance-gallery">
            <h2>{{ $label }}</h2>
            <p>Applied theme: {{ $themes[$appliedTheme] }} · {{ $modes[$mode] }}</p>
            <form class="appearance-mode-form" method="post" action="{{ route('admin.appearance.update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="area" value="{{ $area }}">
                <input type="hidden" name="theme" value="{{ $appliedTheme }}">
                <fieldset>
                    <legend>Color mode</legend>
                    @foreach ($modes as $value => $name)
                        <label><input type="radio" name="appearance" value="{{ $value }}" @checked($mode === $value)> {{ $name }}</label>
                    @endforeach
                </fieldset>
                <button type="submit" class="inventory-secondary">Apply appearance</button>
            </form>
            <div class="appearance-thumbnails">
                @foreach ($themes as $theme => $name)
                    <button type="button" class="inventory-secondary appearance-thumbnail"
                        aria-label="Preview {{ $name }} for {{ $label }}"
                        data-appearance-theme="{{ $theme }}" data-appearance-name="{{ $name }}"
                        data-appearance-area="{{ $area }}" data-appearance-label="{{ $label }}" data-appearance-mode="{{ $mode }}">
                        @include('admin.operations.appearance-sample', ['sampleTheme' => $theme, 'sampleMode' => $mode, 'sampleArea' => $area])
                        <span>{{ $name }}</span>
                    </button>
                @endforeach
            </div>
        </section>

        <dialog class="appearance-dialog inventory-panel" data-appearance-dialog aria-labelledby="appearance-preview-title">
            <form method="post" action="{{ route('admin.appearance.update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="theme">
                <input type="hidden" name="area">
                <h2 id="appearance-preview-title">Theme preview</h2>
                <label for="appearance-mode">Appearance</label>
                <select id="appearance-mode" name="appearance">
                    @foreach ($modes as $mode => $label)
                        <option value="{{ $mode }}">{{ $label }}</option>
                    @endforeach
                </select>
                @include('admin.operations.appearance-sample', ['sampleTheme' => 'blue', 'sampleMode' => 'light', 'sampleArea' => 'admin'])
                <div class="inventory-inline appearance-dialog-actions">
                    <button type="button" class="inventory-secondary" data-appearance-cancel>Cancel</button>
                    <button type="submit">Apply theme</button>
                </div>
            </form>
        </dialog>
    </div>
@endsection

<label class="gg-slot">
    <input type="radio" name="slot_pick" value="{{ $slot['value'] }}" required @checked(old('slot_pick') === $slot['value'])>
    <span>{{ ucfirst($slot['at']->translatedFormat('D j M')) }}<strong>{{ $slot['at']->format('H:i') }}</strong></span>
</label>

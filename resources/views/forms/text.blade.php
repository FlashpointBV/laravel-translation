<div class="input-group">
    <label for="{{ $field }}" v-pre>
        {{ $label }}
    </label>
    <input 
        class="@if($errors->has($field)) error @endif" 
        name="{{ $field }}" 
        id="{{ $field }}" 
        type="text" 
        placeholder="{{ isset($placeholder) ? $placeholder : '' }}"
        value="{{ old($field) }}"
        {{ isset($required) ? 'required' : '' }}>
    @if($errors->has($field))
        @foreach($errors->get($field) as $error)
            <p class="error-text" v-pre>{!! $error !!}</p>
        @endforeach
    @endif
</div>
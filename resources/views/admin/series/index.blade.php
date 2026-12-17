<x-app-layout title="Document numbering">
    <div class="top">
        <div><h1>Document numbering</h1><div class="note">How invoice, order and claim numbers look. Numbers never repeat or go backwards.</div></div>
    </div>
    <form method="POST" action="{{ route('admin.series.update') }}">
        @csrf @method('PUT')
        <section class="box scroll">
            <table>
                <thead><tr><th>Document</th><th>Prefix</th><th class="c">Add year</th><th>Next number</th><th>Digits</th><th>Next one will be</th></tr></thead>
                <tbody>
                @foreach ($series as $s)
                    <tr>
                        <td><b>{{ $s->label }}</b></td>
                        <td style="width:120px"><input type="text" name="series[{{ $s->id }}][prefix]" value="{{ old("series.$s->id.prefix", $s->prefix) }}" aria-label="{{ $s->label }} prefix" @disabled(!$canEdit)></td>
                        <td class="c"><input type="checkbox" name="series[{{ $s->id }}][include_year]" value="1" @checked($s->include_year) aria-label="{{ $s->label }} add year" @disabled(!$canEdit)></td>
                        <td style="width:130px"><input type="number" min="{{ $s->next_number }}" name="series[{{ $s->id }}][next_number]" value="{{ old("series.$s->id.next_number", $s->next_number) }}" aria-label="{{ $s->label }} next number" @disabled(!$canEdit)>
                            @error("series.$s->id.next_number")<span class="error">{{ $message }}</span>@enderror</td>
                        <td style="width:90px"><input type="number" min="1" max="10" name="series[{{ $s->id }}][padding]" value="{{ old("series.$s->id.padding", $s->padding) }}" aria-label="{{ $s->label }} digits" @disabled(!$canEdit)></td>
                        <td><span class="tag">{{ $s->preview() }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
        @if ($canEdit)<div class="row" style="margin-top:14px"><button class="btn" type="submit">Save numbering</button></div>@endif
    </form>
</x-app-layout>

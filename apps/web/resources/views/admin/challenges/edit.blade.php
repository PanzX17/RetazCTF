@extends('admin.layouts.admin-shell')

@section('title', 'Ubah Tantangan - Panel Admin '.config('identitas.nama'))

@section('content')
<div class="space-y-6">
  <div>
    <h1 class="text-xl font-bold text-white">Ubah Tantangan</h1>
    <p class="text-xs text-slate-400 mt-1">{{ $edit['id'] }} · status: {{ ['published' => 'Terbit', 'draft' => 'Draf', 'archived' => 'Arsip'][$edit['status']] ?? $edit['status'] }}. Status diubah dari daftar tantangan.</p>
  </div>

  <div class="form-panel space-y-6">
    @include('admin.challenges._form')
  </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Tambah Barang Utensil')

@section('content')
<x-sf.page-header
    title="Tambah Barang Utensil"
    subtitle="Master Utensil/Project per brand & outlet"
    back="{{ route('master-data.utensil-items.index') }}"
/>

@include('master-data.utensil-items._form', [
    'item' => $item,
    'action' => route('master-data.utensil-items.store'),
])
@endsection

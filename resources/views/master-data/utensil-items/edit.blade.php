@extends('layouts.app')

@section('title', 'Edit Barang Utensil')

@section('content')
<x-sf.page-header
    title="Edit Barang Utensil"
    subtitle="{{ $item->name }}"
    back="{{ route('master-data.utensil-items.show', $item) }}"
/>

@include('master-data.utensil-items._form', [
    'item' => $item,
    'action' => route('master-data.utensil-items.update', $item),
])
@endsection

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Genre;
use Illuminate\Http\Request;

class GenreController extends Controller
{
    public function store(Request $request)
    {
        // A tela de cadastro de filme chama esta rota via fetch e espera JSON.
        $data = $request->validate([
            'tmdb_id' => 'required|integer|unique:genres,tmdb_id',
            'name'    => 'required|string|max:255|unique:genres,name',
        ], [
            'tmdb_id.required' => 'Selecione um gênero válido da lista de sugestões.',
            'tmdb_id.unique'   => 'Este gênero do TMDB já está cadastrado.',
            'name.required'    => 'O nome do gênero é obrigatório.',
            'name.unique'      => 'Já existe um gênero com este nome.',
        ]);

        $genre = Genre::create($data);

        return response()->json([
            'id'      => $genre->id,
            'tmdb_id' => $genre->tmdb_id,
            'name'    => $genre->name,
        ], 201);
    }
}

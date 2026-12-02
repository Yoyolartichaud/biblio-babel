<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Resources\UtilisateurResource;
use App\Models\Reglage;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

/** Comptes (V19, M1, M9, M10). Jetons Sanctum : createToken(), jamais de cookie de session. */
class CompteController extends Controller
{
    public function inscription(Request $request): JsonResponse
    {
        if (! Reglage::inscriptionsOuvertes()) {
            throw ErreurApi::une('ERR_REGISTRATION_CLOSED', 403, 'Les inscriptions sont fermées.');
        }
        $donnees = $request->validate([
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
        ], $this->messages());

        if (Utilisateur::where('email', $donnees['email'])->exists()) {
            throw ErreurApi::doublon('email', 'Un compte utilise déjà cet email.');
        }
        if (Utilisateur::where('pseudo', $donnees['pseudo'])->exists()) {
            throw ErreurApi::doublon('pseudo', 'Ce pseudo est déjà pris.');
        }

        $membre = Utilisateur::create([
            'pseudo' => $donnees['pseudo'],
            'email' => $donnees['email'],
            'mot_de_passe_hache' => Hash::make($donnees['mot_de_passe']),
            'role' => 'membre',
        ]);

        return response()->json($this->session($membre->fresh()), 201);
    }

    public function connexion(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'email' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string'],
        ], $this->messages());

        // Email inconnu ou mot de passe faux : la même réponse, sans dire lequel.
        $membre = Utilisateur::where('email', $donnees['email'])->first();
        if (! $membre || ! Hash::check($donnees['mot_de_passe'], $membre->mot_de_passe_hache)) {
            throw ErreurApi::identifiantsFaux();
        }
        if ($membre->estSuspendu()) {
            throw ErreurApi::une('ERR_ACCOUNT_SUSPENDED', 403, 'Ce compte est suspendu.');
        }
        $membre->forceFill(['derniere_connexion_le' => now()])->save();

        return response()->json($this->session($membre));
    }

    /** Révoque le jeton utilisé pour cet appel. */
    public function deconnexion(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function moi(Request $request): UtilisateurResource
    {
        return new UtilisateurResource($request->user());
    }

    /** M9 : seuls les champs envoyés changent ; email et mot de passe demandent le mot de passe actuel. */
    public function modifier(Request $request): UtilisateurResource
    {
        $membre = $request->user();
        $donnees = $request->validate([
            'pseudo' => ['sometimes', 'string', 'min:1', 'max:30'],
            'email' => ['sometimes', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['sometimes', 'string', 'min:8'],
            'mot_de_passe_actuel' => ['sometimes', 'string'],
        ], $this->messages());
        if (! array_intersect_key($donnees, array_flip(['pseudo', 'email', 'mot_de_passe']))) {
            throw ErreurApi::parametre('pseudo', 'Envoyez au moins un champ à modifier.');
        }

        if (isset($donnees['email']) || isset($donnees['mot_de_passe'])) {
            if (! Hash::check((string) ($donnees['mot_de_passe_actuel'] ?? ''), $membre->mot_de_passe_hache)) {
                throw ErreurApi::identifiantsFaux();
            }
        }
        if (isset($donnees['email']) && Utilisateur::where('email', $donnees['email'])->whereKeyNot($membre->id)->exists()) {
            throw ErreurApi::doublon('email', 'Un compte utilise déjà cet email.');
        }
        if (isset($donnees['pseudo']) && Utilisateur::where('pseudo', $donnees['pseudo'])->whereKeyNot($membre->id)->exists()) {
            throw ErreurApi::doublon('pseudo', 'Ce pseudo est déjà pris.');
        }

        $membre->fill(array_intersect_key($donnees, array_flip(['pseudo', 'email'])));
        if (isset($donnees['mot_de_passe'])) {
            $membre->mot_de_passe_hache = Hash::make($donnees['mot_de_passe']);
        }
        $membre->save();

        return new UtilisateurResource($membre);
    }

    /** M10 : le compte et ses données partent ; ses signalements restent, sans auteur. */
    public function supprimer(Request $request): Response
    {
        $donnees = $request->validate(['mot_de_passe' => ['required', 'string']], $this->messages());
        $membre = $request->user();
        if (! Hash::check($donnees['mot_de_passe'], $membre->mot_de_passe_hache)) {
            throw ErreurApi::identifiantsFaux();
        }

        $membre->tokens()->delete();   // toutes ses sessions sont fermées
        $membre->delete();             // cascades (migrations) : marque-pages, collections, annotations…

        return response()->noContent();
    }

    private function session(Utilisateur $membre): array
    {
        return [
            'jeton' => $membre->createToken('application-web')->plainTextToken,
            'type' => 'Bearer',
            'utilisateur' => (new UtilisateurResource($membre))->resolve(),
        ];
    }

    private function messages(): array
    {
        return [
            'required' => 'Ce champ est obligatoire.',
            'string' => 'Ce champ doit être une chaîne.',
            'email' => 'L\'email n\'est pas valide.',
            'pseudo.max' => 'Le pseudo fait au plus 30 caractères.',
            'mot_de_passe.min' => 'Le mot de passe doit faire au moins 8 caractères.',
            'min' => 'Ce champ est trop court.',
            'max' => 'Ce champ est trop long.',
        ];
    }
}

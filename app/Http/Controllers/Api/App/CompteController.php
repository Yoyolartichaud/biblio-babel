<?php

namespace App\Http\Controllers\Api\App;

use App\Babel\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConnexionRequest;
use App\Http\Requests\InscriptionRequest;
use App\Http\Requests\ModifierCompteRequest;
use App\Http\Requests\SupprimerCompteRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

/** Comptes (V19, M1, M9, M10). Jetons Sanctum : createToken(), jamais de cookie de session. */
class CompteController extends Controller
{
    /** Inscriptions fermées (403) et règles des champs (422) : InscriptionRequest. */
    public function inscription(InscriptionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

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

    public function connexion(ConnexionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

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
    public function modifier(ModifierCompteRequest $request): UtilisateurResource
    {
        $membre = $request->user();
        $donnees = $request->validated();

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
    public function supprimer(SupprimerCompteRequest $request): Response
    {
        $donnees = $request->validated();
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
}

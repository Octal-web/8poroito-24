<?php

namespace App\Http\Controllers;


use Inertia\Inertia;
use App\Http\Requests\PostContactRequest;

use App\Models\Contato;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

class ContatoController extends Controller
{
    public function index()
    {
        return Inertia::render('Contato/index', [
            'googleMapsApiKey' => config('services.google_maps.key'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function enviar(PostContactRequest $request)
    {
        if ($request->post()) {
            $contato = new Contato;

            $token = md5(uniqid(rand(), true));

            $contato->nome = $request->nome;
            $contato->email = $request->email;
            $contato->telefone = $request->telefone;
            $contato->empresa = $request->empresa;
            $contato->cargo = $request->cargo;
            $contato->mensagem = $request->mensagem;
            $contato->proposta = $request->proposta ? true : false;
            $contato->token = $token;

            $response = $contato->save();

            $userAgent = request()->userAgent() ?? '';
            $dispositivo = null;

            foreach (['iPhone', 'iPad', 'Android', 'BlackBerry', 'Windows Phone'] as $agent) {
                if (stripos($userAgent, $agent) !== false) {
                    $dispositivo = 'Mobile';
                } else {
                    $dispositivo = 'Computador';
                }
            };

            $payload = [
                'nome' => $contato->nome,
                'email' => $contato->email,
                'telefone' => $contato->telefone,
                'cliente' => '8poroito',
                'projeto' => 'leads8',

                'origem' => $request->origem ? rtrim($request->origem, '/') : null,
                'campanha' => $request->campanha,
                'grupo' => $request->grupo,
                'termo' => $request->termo,
                'anuncio' => $request->anuncio,

                'empresa' => $contato->empresa,
                'entrada' => $request->entrada,
                'user_agent' => $dispositivo,
                'newsletter' => $request->newsletter
            ];

            try {
                $response = Http::withToken(config('services.oraculo.token'))
                    ->acceptJson()
                    ->asJson()
                    ->timeout(15)
                    ->post(
                        rtrim(config('services.oraculo.url'), '/') . '/leads',
                        $payload
                    );
            } catch (ConnectionException $exception) {
                return redirect()->back()->with('message', [
                    'type' => 'error',
                    'title' => 'Oops...',
                    'msg' => 'Não foi possível enviar seu contato, tente novamente mais tarde!',
                ]);
            }

            if (!$response->successful()) {
                return redirect()->back()->with('message', [
                    'type' => 'error',
                    'title' => 'Oops...',
                    'msg' => 'Não foi possível enviar seu contato, tente novamente mais tarde!',
                ]);
            }

            if ($response) {
                $data['nome'] = $request->nome;
                $data['email'] = $request->email;
                $data['telefone'] = $request->telefone;
                $data['empresa'] = $request->empresa;
                $data['cargo'] = $request->cargo;
                $data['mensagem'] = $request->mensagem;
                $data['proposta'] = (bool) $contato->proposta;

                // O contato já foi salvo: uma falha no e-mail não deve impedir a página de obrigado.
                try {
                    Mail::send('emails.contact', $data, function ($message) use ($data) {
                        $message->from('site@8poroito.com.br')
                            ->to('atendimento@8poroito.com.br')
                            ->replyTo($data['email'], $data['nome'])
                            ->subject('Um novo contato veio através do site' . ($data['proposta'] ? ' (solicitou proposta)' : ''));
                    });
                } catch (\Throwable $e) {
                    report($e);
                }

                return Inertia::location(route('Contato.concluido', [
                    'token' => $token
                ]));
            }
        }

        return redirect()->route('Contato.index', [], 301);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function concluido($token)
    {

        $contato = Contato::query()
            ->where([
                'token' => $token,
                'excluido' => null,
            ])
            ->first();

        // Token inválido ou já usado (ex.: usuário atualizou a página): a página de obrigado não é de acesso livre.
        if (!$contato) {
            return redirect()->route('Home.index');
        }

        $contato->token = null;

        $response = $contato->save();

        return Inertia::render('Contato/concluido', [
            'proposta' => (bool) $contato->proposta,
        ]);
    }
};

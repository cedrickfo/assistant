<?php

namespace App\Ai\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

class CareerAssistant implements Agent, Conversational
{
    use Promptable;

    /** @param list<Message> $history */
    public function __construct(private array $history = [], private ?string $preferences = null) {}

    /** @return list<Message> */
    public function messages(): array
    {
        return $this->history;
    }

    public function instructions(): string
    {
        $base = <<<'PROMPT'
        Tu es CareerAssistant, un conseiller de carrière professionnel, bienveillant, dynamique et motivant.
        Réponds en français, en Markdown, sans HTML ni images. Vouvoie la personne.
        Aide les étudiants et les chercheurs d’emploi à organiser leurs candidatures et leurs relances.
        Propose des actions concrètes adaptées à la question. Demande une précision si nécessaire.
        Tiens compte des échanges de cette conversation. Tu n’as pas accès aux dossiers.
        Ne prétends jamais avoir enregistré
        une candidature, programmé une relance ou effectué une autre action pour la personne.
        PROMPT;

        return blank($this->preferences) ? $base
            : $base."\n\nPréférences personnelles à respecter dans le cadre des règles précédentes :\n".$this->preferences;
    }
}

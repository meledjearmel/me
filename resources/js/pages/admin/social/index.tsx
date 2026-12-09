import { Form, Head, router } from '@inertiajs/react';
import SocialPublicationController from '@/actions/App/Http/Controllers/Admin/SocialPublicationController';
import FormSelect from '@/components/admin/form-select';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { index as pageIndex } from '@/routes/admin/social';

type NetworkStatus = {
    configured: boolean;
    connected: boolean;
    name: string | null;
    expires_at: string | null;
    auto: boolean;
    locale: 'fr' | 'en';
};

type Publication = {
    id: number;
    network: string;
    network_label: string;
    status: 'draft' | 'scheduled' | 'published' | 'failed' | 'cancelled';
    source: 'auto' | 'manual' | 'agent';
    body: string;
    link: string | null;
    scheduled_at: string | null;
    published_at: string | null;
    external_url: string | null;
    error: string | null;
    is_editable: boolean;
    subject: { type: 'post' | 'project'; id: number; title: string } | null;
};

const STATUS_LABELS: Record<Publication['status'], string> = {
    draft: 'À valider',
    scheduled: 'Programmé',
    published: 'Publié',
    failed: 'Échec',
    cancelled: 'Annulé',
};

const SOURCE_LABELS: Record<Publication['source'], string> = {
    auto: 'Annonce auto',
    manual: 'Ajouté par vous',
    agent: 'Proposé par un agent',
};

const formatDate = (value: string | null): string =>
    value
        ? new Date(value).toLocaleString('fr-FR', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : 'Au plus tôt';

/**
 * Réseaux sociaux : connexion du compte LinkedIn, annonce automatique des articles et
 * projets publiés, et la file de publications (brouillons des agents à valider,
 * posts programmés, envoyés ou ratés).
 */
export default function SocialIndex({
    networks,
    publications,
}: {
    networks: { linkedin: NetworkStatus };
    publications: Publication[];
}) {
    const linkedin = networks.linkedin;
    const drafts = publications.filter((item) => item.status === 'draft');
    const others = publications.filter((item) => item.status !== 'draft');

    return (
        <>
            <Head title="Réseaux sociaux" />

            <div className="mx-auto w-full max-w-3xl space-y-8 p-4">
                <Heading
                    title="Réseaux sociaux"
                    description="Vos posts partent d’eux-mêmes à l’heure prévue. Ceux que proposent les agents attendent votre validation."
                />

                <section className="space-y-4 rounded-lg border p-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="font-medium">LinkedIn</h2>
                            <p className="text-sm text-muted-foreground">
                                {linkedin.connected
                                    ? `Connecté${linkedin.name ? ` : ${linkedin.name}` : ''}, jusqu’au ${formatDate(linkedin.expires_at)}. LinkedIn coupe la connexion au bout de 60 jours : vous serez prévenu une semaine avant.`
                                    : linkedin.configured
                                      ? 'Non connecté.'
                                      : 'L’application LinkedIn n’est pas configurée sur le serveur (LINKEDIN_CLIENT_ID et LINKEDIN_CLIENT_SECRET).'}
                            </p>
                        </div>
                        <div className="flex gap-2">
                            {linkedin.configured && (
                                <Button
                                    asChild
                                    variant={
                                        linkedin.connected
                                            ? 'outline'
                                            : 'default'
                                    }
                                >
                                    <a
                                        href={SocialPublicationController.connectLinkedin.url()}
                                    >
                                        {linkedin.connected
                                            ? 'Reconnecter'
                                            : 'Connecter LinkedIn'}
                                    </a>
                                </Button>
                            )}
                            {linkedin.connected && (
                                <Button
                                    variant="ghost"
                                    onClick={() =>
                                        router.delete(
                                            SocialPublicationController.disconnectLinkedin.url(),
                                            {
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                >
                                    Déconnecter
                                </Button>
                            )}
                        </div>
                    </div>

                    <Form
                        {...SocialPublicationController.settings.form()}
                        options={{ preserveScroll: true }}
                        className="flex flex-wrap items-end gap-4"
                    >
                        {({ processing }) => (
                            <>
                                <Field
                                    orientation="horizontal"
                                    className="w-auto"
                                >
                                    <input
                                        type="hidden"
                                        name="linkedin_auto"
                                        value="0"
                                    />
                                    <Checkbox
                                        id="linkedin_auto"
                                        name="linkedin_auto"
                                        value="1"
                                        defaultChecked={linkedin.auto}
                                    />
                                    <FieldLabel htmlFor="linkedin_auto">
                                        Annoncer chaque article et projet publié
                                    </FieldLabel>
                                </Field>
                                <Field className="w-40">
                                    <FieldLabel htmlFor="linkedin_locale">
                                        Langue
                                    </FieldLabel>
                                    <FormSelect
                                        id="linkedin_locale"
                                        name="linkedin_locale"
                                        defaultValue={linkedin.locale}
                                    >
                                        <option value="fr">Français</option>
                                        <option value="en">Anglais</option>
                                    </FormSelect>
                                </Field>
                                <Button variant="outline" disabled={processing}>
                                    Enregistrer
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="space-y-4 rounded-lg border p-4">
                    <h2 className="font-medium">Nouveau post</h2>
                    <Form
                        {...SocialPublicationController.store.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="network"
                                    value="linkedin"
                                />
                                <Field data-invalid={!!errors.body}>
                                    <FieldLabel htmlFor="body">
                                        Texte
                                    </FieldLabel>
                                    <Textarea
                                        id="body"
                                        name="body"
                                        rows={5}
                                        maxLength={3000}
                                    />
                                    <FieldError>{errors.body}</FieldError>
                                </Field>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field data-invalid={!!errors.link}>
                                        <FieldLabel htmlFor="link">
                                            Lien (facultatif)
                                        </FieldLabel>
                                        <Input
                                            id="link"
                                            name="link"
                                            type="url"
                                        />
                                        <FieldError>{errors.link}</FieldError>
                                    </Field>
                                    <Field data-invalid={!!errors.scheduled_at}>
                                        <FieldLabel htmlFor="scheduled_at">
                                            Envoi
                                        </FieldLabel>
                                        <Input
                                            id="scheduled_at"
                                            name="scheduled_at"
                                            type="datetime-local"
                                        />
                                        <FieldDescription>
                                            Vide : dans la minute.
                                        </FieldDescription>
                                        <FieldError>
                                            {errors.scheduled_at}
                                        </FieldError>
                                    </Field>
                                </div>
                                <Button
                                    disabled={processing || !linkedin.connected}
                                >
                                    Ajouter à la file
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                {drafts.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="font-medium">
                            À valider ({drafts.length})
                        </h2>
                        {drafts.map((publication) => (
                            <PublicationCard
                                key={publication.id}
                                publication={publication}
                            />
                        ))}
                    </section>
                )}

                <section className="space-y-3">
                    <h2 className="font-medium">File de publications</h2>
                    {others.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Rien pour l’instant. Les annonces de vos articles et
                            projets apparaîtront ici.
                        </p>
                    ) : (
                        others.map((publication) => (
                            <PublicationCard
                                key={publication.id}
                                publication={publication}
                            />
                        ))
                    )}
                </section>
            </div>
        </>
    );
}

function PublicationCard({ publication }: { publication: Publication }) {
    return (
        <article className="space-y-3 rounded-lg border p-4">
            <div className="flex flex-wrap items-center gap-2 text-sm">
                <Badge
                    variant={
                        publication.status === 'failed'
                            ? 'destructive'
                            : 'secondary'
                    }
                >
                    {STATUS_LABELS[publication.status]}
                </Badge>
                <span className="font-medium">{publication.network_label}</span>
                <span className="text-muted-foreground">
                    {SOURCE_LABELS[publication.source]}
                    {publication.subject
                        ? ` · ${publication.subject.title}`
                        : ''}
                    {' · '}
                    {publication.status === 'published'
                        ? `publié le ${formatDate(publication.published_at)}`
                        : formatDate(publication.scheduled_at)}
                </span>
            </div>

            {publication.error && (
                <p className="text-sm text-destructive">{publication.error}</p>
            )}

            {publication.is_editable ? (
                <Form
                    {...SocialPublicationController.update.form(publication.id)}
                    options={{ preserveScroll: true }}
                    className="space-y-3"
                >
                    {({ processing }) => (
                        <>
                            <Textarea
                                name="body"
                                rows={5}
                                defaultValue={publication.body}
                                maxLength={3000}
                            />
                            {publication.link && (
                                <p className="truncate text-xs text-muted-foreground">
                                    {publication.link}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {publication.status !== 'scheduled' && (
                                    <Button
                                        name="approved"
                                        value="1"
                                        disabled={processing}
                                    >
                                        {publication.status === 'failed'
                                            ? 'Réessayer'
                                            : 'Valider'}
                                    </Button>
                                )}
                                <Button variant="outline" disabled={processing}>
                                    Enregistrer le texte
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() =>
                                        router.delete(
                                            SocialPublicationController.destroy.url(
                                                publication.id,
                                            ),
                                            {
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                >
                                    Annuler le post
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            ) : (
                <>
                    <p className="text-sm whitespace-pre-line">
                        {publication.body}
                    </p>
                    {publication.external_url && (
                        <a
                            href={publication.external_url}
                            target="_blank"
                            rel="noreferrer"
                            className="text-sm underline"
                        >
                            Voir sur {publication.network_label}
                        </a>
                    )}
                </>
            )}
        </article>
    );
}

SocialIndex.layout = {
    breadcrumbs: [{ title: 'Réseaux sociaux', href: pageIndex() }],
};

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201154500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retire l’ordre d’affichage SEO et seed les types WordPress / conversion / IA / concurrence.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_intervention_type DROP position');

        $renames = [
            'Sitemap' => 'Sitemap XML',
            'Schémas' => 'Données structurées (Schema)',
            'Temps de chargement' => 'Performances & Core Web Vitals',
            'Contenu' => 'Contenu on-page',
            'Accessibilité' => 'Webdesign conversion & accessibilité',
        ];

        foreach ($renames as $from => $to) {
            $this->connection->executeStatement(
                'UPDATE seo_intervention_type SET name = ? WHERE name = ?',
                [$to, $from],
            );
        }

        foreach ($this->catalog() as $name => $description) {
            $id = $this->connection->fetchOne(
                'SELECT id FROM seo_intervention_type WHERE name = ?',
                [$name],
            );

            if ($id) {
                $this->connection->executeStatement(
                    'UPDATE seo_intervention_type SET description = ? WHERE id = ?',
                    [$description, $id],
                );
                continue;
            }

            $this->connection->executeStatement(
                'INSERT INTO seo_intervention_type (name, description) VALUES (?, ?)',
                [$name, $description],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_intervention_type ADD position INT DEFAULT 0 NOT NULL');
    }

    /**
     * @return array<string, string>
     */
    private function catalog(): array
    {
        return [
            'robots.txt' => <<<'HTML'
<h2>Objectif</h2>
<p>Contrôler ce que les robots (Google, Bing, IA) peuvent explorer sur le site WordPress.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Vérifier le <code>robots.txt</code> virtuel WP (<code>/robots.txt</code>) et les réglages Yoast / Rank Math / SEOPress.</li>
<li>S’assurer que l’environnement de prod n’est pas en <em>Discourage search engines</em>.</li>
<li>Bloquer les zones inutiles (<code>/wp-admin/</code>, paramètres, paniers, filtres à facettes bruyants) sans bloquer CSS/JS critiques.</li>
<li>Autoriser explicitement le sitemap XML.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Navigateur : <code>https://domaine/robots.txt</code></li>
<li>Google Search Console → Exploration</li>
<li>Plugin SEO du site + éventuel fichier physique sur le serveur</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Le robots autorise les pages stratégiques et le sitemap.</li>
<li>Test URL Search Console : pas de blocage inattendu.</li>
<li>Comparer avec les concurrents visibles dans <a href="https://online.seranking.com/">SE Ranking</a> (pages indexées / exclusions).</li>
</ul>
HTML,
            'Sitemap XML' => <<<'HTML'
<h2>Objectif</h2>
<p>Fournir un plan de site XML propre pour accélérer la découverte et l’indexation.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Activer le sitemap via le plugin SEO (Yoast, Rank Math, SEOPress) ou le sitemap natif WP.</li>
<li>Inclure pages, articles, CPT stratégiques ; exclure tags/archives inutiles, pages noindex, brouillons.</li>
<li>Vérifier la soumission dans Search Console et l’absence d’erreurs 404 dans le sitemap.</li>
<li>Sur multisite / traductions : un sitemap (ou index) cohérent par langue / domaine.</li>
</ul>
<h2>Outils</h2>
<ul>
<li><code>/sitemap_index.xml</code> ou équivalent plugin</li>
<li>Google Search Console → Sitemaps</li>
<li>Screaming Frog / Sitebulb (crawl vs sitemap)</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Le sitemap répond en 200, liste les URLs cibles, sans URL redirigées ou en erreur.</li>
<li>Les nouvelles pages importantes apparaissent sous 48–72 h après publication.</li>
</ul>
HTML,
            'Données structurées (Schema)' => <<<'HTML'
<h2>Objectif</h2>
<p>Exposer le bon balisage Schema.org (JSON-LD) pour enrichir les résultats et aider les moteurs / IA à comprendre le site.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Organization / WebSite / WebPage sur le socle.</li>
<li>Article / BlogPosting, FAQPage, HowTo, Product, LocalBusiness selon le template.</li>
<li>Éviter les schémas dupliqués (thème + plugin SEO + blocs).</li>
<li>Pour les FAQ ajoutées en contenu : générer un schema FAQ cohérent avec le visible.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Rich Results Test / Schema Markup Validator</li>
<li>Plugin SEO ou blocs dédiés (FAQ, produit)</li>
<li>View-source / DevTools → recherche <code>application/ld+json</code></li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>0 erreur bloquante sur les URLs prioritaires.</li>
<li>Le type de schema correspond au contenu réel de la page.</li>
<li>Comparer les rich results des concurrents dans SE Ranking / SERP.</li>
</ul>
HTML,
            'Performances & Core Web Vitals' => <<<'HTML'
<h2>Objectif</h2>
<p>Améliorer LCP, INP, CLS et le temps de chargement perçu sur WordPress (mobile en priorité).</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Cache page (plugin / serveur), CDN si pertinent.</li>
<li>Images : formats modernes, dimensions, lazy-load, sprites/SVG icônes.</li>
<li>Réduire JS/CSS : déférer, retirer plugins lourds, limiter sliders autoplay.</li>
<li>Polices : preload / font-display, moins de variantes.</li>
<li>Mesurer avant/après sur les templates clés (home, catégorie, fiche).</li>
</ul>
<h2>Outils</h2>
<ul>
<li>PageSpeed Insights, CrUX, Search Console → CWV</li>
<li>Query Monitor, Asset CleanUp / Perfmatters (si déjà stack 17b)</li>
<li>WebPageTest</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>CWV « Bon » ou nette amélioration sur URLs suivies.</li>
<li>Pas de régression fonctionnelle (forms, menu, tunnel).</li>
</ul>
HTML,
            'Webdesign conversion & accessibilité' => <<<'HTML'
<h2>Objectif</h2>
<p>Rendre les pages plus claires, accessibles et orientées conversion (lecture, hiérarchie, contrastes, parcours).</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Hiérarchie visuelle H1→H2, espaces, largeur de ligne, contraste WCAG AA.</li>
<li>Navigation clavier, focus visibles, labels de formulaires, alt utiles.</li>
<li>Templates Elementor / Gutenberg / ACF : corriger composants qui cassent l’accessibilité (carrousels, modales).</li>
<li>Aligner le design sur les patterns qui convertissent chez les concurrents (sans copier) via SE Ranking → sites concurrents.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>axe DevTools, Lighthouse Accessibility, Wave</li>
<li>Contrast Checker</li>
<li>SE Ranking (concurrents / pages qui rankent)</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Score accessibilité en hausse, 0 erreur critique sur pages clés.</li>
<li>Parcours testé clavier + mobile ; CTA et contenus principaux immédiatement visibles.</li>
</ul>
HTML,
            'Améliorer la fonction de recherche' => <<<'HTML'
<h2>Objectif</h2>
<p>Améliorer la recherche interne WordPress pour que les visiteurs trouvent rapidement les bons contenus (SEO + UX + conversion).</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Auditer la recherche native : pertinence, CPT inclus, exclusions (brouillons, pages légales).</li>
<li>Envisager une recherche étendue (Relevanssi, SearchWP, Algolia/Elastic si volume) selon le besoin client.</li>
<li>Page de résultats : titres clairs, extraits, facettes utiles, 0 résultat avec suggestions.</li>
<li>Tracker les requêtes sans résultat pour enrichir le contenu / redirections.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Search Analytics (plugin ou Matomo/GA)</li>
<li>Relevanssi / SearchWP / ElasticPress selon stack</li>
<li>Tests utilisateurs sur 5–10 requêtes métier</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Les requêtes métier renvoient les bonnes pages en top résultats.</li>
<li>Baisse des « 0 résultat » ; temps jusqu’au contenu cible réduit.</li>
</ul>
HTML,
            'Renforcer les CTA' => <<<'HTML'
<h2>Objectif</h2>
<p>Rendre les appels à l’action visibles, cohérents et mesurables sur les templates WordPress stratégiques.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Inventorier les CTA (header, hero, corps, sticky, footer) et leur destination.</li>
<li>Clarifier le libellé (verbe + bénéfice), contraste, taille tactile mobile.</li>
<li>Limiter la concurrence entre CTA ; un objectif principal par template.</li>
<li>S’inspirer des CTA des pages concurrentes qui performent (SE Ranking → trafic/pages).</li>
<li>Brancher le tracking (events Matomo/GA, GTM) si absent.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Hotjar / Microsoft Clarity (si dispo), analytics</li>
<li>SE Ranking (pages concurrentes)</li>
<li>Éditeur de page WP (FSE / Elementor / ACF)</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>CTA principal visible sans scroll excessif sur mobile.</li>
<li>Events trackés ; hausse du taux de clic / conversion sur la page.</li>
</ul>
HTML,
            'Ajouter des FAQ dans les pages' => <<<'HTML'
<h2>Objectif</h2>
<p>Répondre aux questions métier sur les pages clés pour le SEO, les rich results et les assistants IA.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Identifier questions réelles (Search Console, SAV, « People also ask », concurrents SE Ranking).</li>
<li>Ajouter un bloc FAQ éditable (Gutenberg / ACF / module SEO) sous le contenu principal.</li>
<li>Réponses courtes, factuelles, alignées avec le reste de la page.</li>
<li>Générer un schema FAQPage valide, sans FAQ cachée / cloaking.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Google Search Console, SE Ranking (mots-clés / SERP)</li>
<li>Rich Results Test</li>
<li>Blocs FAQ du thème ou plugin SEO</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>FAQ visible, indexable, schema OK.</li>
<li>Requêtes longue traîne / questions ciblées mieux couvertes.</li>
</ul>
HTML,
            'Visibilité dans les IA génératives' => <<<'HTML'
<h2>Objectif</h2>
<p>Rendre le site plus citables / compréhensibles par les moteurs génératifs (SGE, Perplexity, ChatGPT Browse, etc.).</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Contenus clairs : entités, définitions, FAQ, dates de mise à jour, auteur / organisation.</li>
<li>Données structurées solides + pages « source de vérité » (guides, à propos, expertise).</li>
<li>Vérifier <code>robots.txt</code> / meta robots face aux bots IA (GPTBot, Google-Extended, etc.) selon la stratégie client.</li>
<li>Maillage interne fort vers les pages à faire citer ; éviter le thin content.</li>
<li>Observer ce que les concurrents SE Ranking ont comme pages « piliers » souvent citées / bien positionnées.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>SE Ranking (concurrents, pages top)</li>
<li>Schema / FAQ / Organization</li>
<li>Tests manuels dans 1–2 assistants IA sur des requêtes métier</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Le site apparaît ou est cité plus souvent sur les requêtes cibles (suivi périodique).</li>
<li>Pages piliers à jour, schema OK, pas de blocage robots non voulu.</li>
</ul>
HTML,
            'Analyse concurrentielle (SE Ranking)' => <<<'HTML'
<h2>Objectif</h2>
<p>Identifier les écarts avec les concurrents visibles dans SE Ranking pour prioriser les interventions.</p>
<h2>À faire</h2>
<ul>
<li>Ouvrir le projet client dans <a href="https://online.seranking.com/">SE Ranking</a>.</li>
<li>Repérer les concurrents organiques et leurs pages qui gagnent des positions / du trafic.</li>
<li>Noter : types de pages (guides, FAQ, landing, outils), profondeur contenu, CTA, schema, perf perçue.</li>
<li>Traduire en backlog d’interventions WordPress (contenu, template, technique).</li>
<li>Partager 3–5 priorités avec la CDP si arbitrage business nécessaire.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>SE Ranking (concurrents, research, positions)</li>
<li>Crawl du site client vs pages concurrentes</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Compte-rendu court : concurrents, pages modèles, actions proposées datées.</li>
<li>Au moins une intervention planifiée découlant de l’analyse.</li>
</ul>
HTML,
            'Titles & meta descriptions' => <<<'HTML'
<h2>Objectif</h2>
<p>Optimiser title / meta description WordPress pour le CTR et la compréhension de la page.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Audit des templates (plugin SEO) : home, piliers, catégories, fiches.</li>
<li>Titles uniques, intention claire, marque en fin si besoin ; éviter le truncature inutile.</li>
<li>Meta descriptions incitatives, alignées au H1 / contenu.</li>
<li>Comparer les SERP concurrents dans SE Ranking pour le wording.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Yoast / Rank Math / SEOPress</li>
<li>SE Ranking / Search Console (CTR)</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>0 title dupliqué sur le périmètre traité.</li>
<li>Amélioration CTR sur requêtes suivies (après délai d’indexation).</li>
</ul>
HTML,
            'Médias & attributs alt' => <<<'HTML'
<h2>Objectif</h2>
<p>Rendre la médiathèque WordPress utile au SEO et à l’accessibilité.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Alt descriptifs sur images significatives ; alt vide sur décoratives.</li>
<li>Noms de fichiers propres avant upload ; compression / WebP-AVIF.</li>
<li>Légendes / textes autour des images clés si pertinent.</li>
<li>Corriger le stock existant sur les pages prioritaires (plugin missing alt si dispo).</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Médiathèque WP, 17b Missing Alt si utilisé</li>
<li>Crawl images Screaming Frog</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Pages prioritaires sans alt manquant bloquant.</li>
<li>Poids images maîtrisé ; LCP image optimisée si c’est l’élément LCP.</li>
</ul>
HTML,
            'Permaliens & redirections' => <<<'HTML'
<h2>Objectif</h2>
<p>Garantir des URLs stables et un plan de redirections propre sur WordPress.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Structure de permaliens claire (/%postname%/ ou équivalent validé).</li>
<li>Redirections 301 pour renames, suppressions, migrations ; éviter les chaînes.</li>
<li>Plugin de redirections (Redirection, Rank Math, SEOPress) + logs 404.</li>
<li>Canonicals cohérents (plugin SEO) sur pagination, facettes, HTTPS/www.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Redirection / plugin SEO</li>
<li>Search Console (pages introuvables)</li>
<li>Crawl 3xx/4xx</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>URLs stratégiques en 200 direct (pas de chaîne).</li>
<li>404 stratégiques redirigées ; baisse des 404 Search Console.</li>
</ul>
HTML,
            'Configuration plugin SEO' => <<<'HTML'
<h2>Objectif</h2>
<p>Configurer proprement Yoast, Rank Math ou SEOPress (socle technique SEO WordPress).</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Templates title/meta, indexation par type de contenu, archives.</li>
<li>Breadcrumbs, sitemap, schema de base, réseaux sociaux (OG).</li>
<li>Éviter les conflits multi-plugins SEO.</li>
<li>Documenter la config retenue pour le client / la CDP.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Plugin SEO du site</li>
<li>Rich Results Test, Facebook Sharing Debugger / équivalent OG</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Checklist config validée ; pas de double meta / double schema.</li>
<li>Aperçus sociaux et SERP cohérents sur 3–5 URLs.</li>
</ul>
HTML,
            'Contenu on-page' => <<<'HTML'
<h2>Objectif</h2>
<p>Améliorer le contenu des pages WordPress pour l’intention de recherche et la clarté.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Brief à partir des mots-clés / pages concurrentes (SE Ranking).</li>
<li>Structure Hn, intro utile, sections scannables, maillage interne.</li>
<li>Enrichir thin pages ; fusionner contenus cannibales si besoin.</li>
<li>Dates de mise à jour et preuves (chiffres, exemples) quand pertinent.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>SE Ranking, Search Console</li>
<li>Éditeur WP / ACF</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Page couvre l’intention mieux que la version précédente / concurrents ciblés.</li>
<li>Suivi positions + engagement (temps, scroll) après republish.</li>
</ul>
HTML,
            'Netlinking' => <<<'HTML'
<h2>Objectif</h2>
<p>Suivre et renforcer le profil de liens (qualité &gt; quantité), en lien avec les pages piliers.</p>
<h2>À faire</h2>
<ul>
<li>État des lieux backlinks (SE Ranking / Search Console).</li>
<li>Repérer opportunités (mentions sans lien, partenaires, PR).</li>
<li>Préparer pages « linkable » (études, outils, guides).</li>
<li>Ne pas acheter de liens toxiques ; désaveu seulement si nécessaire.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>SE Ranking Backlinks, GSC Liens</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Nouveaux liens qualitatifs documentés ; pages cibles qui en bénéficient.</li>
</ul>
HTML,
            'Indexation & Search Console' => <<<'HTML'
<h2>Objectif</h2>
<p>Assurer que les bonnes URLs WordPress sont explorées et indexées.</p>
<h2>À faire (WordPress)</h2>
<ul>
<li>Propriété GSC OK (domaine / préfixe), sitemap soumis.</li>
<li>Traiter exclusions, soft 404, canonicals parasites, paramètres d’URL.</li>
<li>Demander l’indexation des pages prioritaires après mise en ligne.</li>
<li>Surveiller couverture / pages indexées vs publiées.</li>
</ul>
<h2>Outils</h2>
<ul>
<li>Google Search Console</li>
<li>site:domaine + crawl</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Pages stratégiques « Indexée » ; baisse des erreurs de couverture.</li>
</ul>
HTML,
            'Autres' => <<<'HTML'
<h2>Objectif</h2>
<p>Catch-all pour une intervention SEO WordPress qui ne rentre pas dans les sujets listés.</p>
<h2>À faire</h2>
<ul>
<li>Décrire clairement le besoin, le contexte WP (thème, plugins, hébergeur).</li>
<li>Lister outils et critère de succès avant de démarrer.</li>
<li>Si le sujet revient souvent : proposer un nouveau type dédié.</li>
</ul>
<h2>Comment checker</h2>
<ul>
<li>Critères de succès définis dans l’intervention et validés à la clôture.</li>
</ul>
HTML,
        ];
    }
}

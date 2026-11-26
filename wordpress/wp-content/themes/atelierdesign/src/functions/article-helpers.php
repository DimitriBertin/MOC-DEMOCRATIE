<?php
/**
 * Article helpers
 *
 *  - Thematiques principales d'un article (thematiques racines, sans les sous-thematiques)
 *  - Auteur·rices d'un article (liens vers leur fiche)
 *  - Formats d'un article (icone "podcast" / "debat")
 *  - Archive des auteur·rices (tri alphabetique, sans pagination)
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ─────────────────────────────────────────────
 * Thematiques principales
 * ───────────────────────────────────────────── */

if (!function_exists('ad_get_main_thematiques')) {
    /**
     * Thematiques principales (racines) d'un article.
     *
     * Un article peut etre rattache a des sous-thematiques : on remonte
     * chacune jusqu'a sa thematique racine, puis on dedoublonne en gardant
     * l'ordre de saisie.
     *
     * @param int $post_id
     * @return WP_Post[]
     */
    function ad_get_main_thematiques($post_id) {
        $thematiques = function_exists('get_field') ? get_field('thematiques', $post_id) : null;

        if (empty($thematiques)) {
            return [];
        }

        $main = [];

        foreach ((array) $thematiques as $thematique) {
            $id = $thematique instanceof WP_Post ? $thematique->ID : (int) $thematique;
            if (!$id) {
                continue;
            }

            $ancestors = get_post_ancestors($id);
            $root_id   = !empty($ancestors) ? (int) end($ancestors) : $id;

            if (isset($main[$root_id]) || get_post_status($root_id) !== 'publish') {
                continue;
            }

            $root = get_post($root_id);
            if ($root instanceof WP_Post) {
                $main[$root_id] = $root;
            }
        }

        return array_values($main);
    }
}

/* ─────────────────────────────────────────────
 * Auteur·rices
 * ───────────────────────────────────────────── */

if (!function_exists('ad_get_article_auteurs')) {
    /**
     * Auteur·rices publie·es d'un article (aucune distinction principal / secondaire).
     *
     * @param int $post_id
     * @return WP_Post[]
     */
    function ad_get_article_auteurs($post_id) {
        $auteurs = function_exists('get_field') ? get_field('auteurs', $post_id) : null;

        if (empty($auteurs)) {
            return [];
        }

        $result = [];

        foreach ((array) $auteurs as $auteur) {
            $auteur = $auteur instanceof WP_Post ? $auteur : get_post((int) $auteur);

            if ($auteur instanceof WP_Post && $auteur->post_type === 'auteur' && $auteur->post_status === 'publish') {
                $result[$auteur->ID] = $auteur;
            }
        }

        return array_values($result);
    }
}

if (!function_exists('ad_join_names')) {
    /**
     * "A", "A et B", "A, B et C"
     *
     * @param string[] $items
     * @return string
     */
    function ad_join_names($items) {
        $items = array_values($items);
        $count = count($items);

        if ($count <= 1) {
            return $items[0] ?? '';
        }

        $last = array_pop($items);

        return implode(', ', $items) . ' et ' . $last;
    }
}

if (!function_exists('ad_render_article_auteurs')) {
    /**
     * Affiche "Par <auteur·rice>, <auteur·rice> et <auteur·rice>".
     *
     * @param int   $post_id
     * @param array $args {
     *   @type bool   $links  Noms cliquables vers la fiche (false dans un element deja cliquable, ex. une carte).
     *   @type string $class  Classes du conteneur.
     *   @type string $prefix Texte avant les noms.
     * }
     */
    function ad_render_article_auteurs($post_id, $args = []) {
        $args = wp_parse_args($args, [
            'links'  => true,
            'class'  => '',
            'prefix' => 'Par ',
        ]);

        $auteurs = ad_get_article_auteurs($post_id);

        if (empty($auteurs)) {
            return;
        }

        $names = array_map(function ($auteur) use ($args) {
            $name = esc_html(get_the_title($auteur->ID));

            if (!$args['links']) {
                return $name;
            }

            return sprintf(
                '<a href="%s" class="article-auteurs__link">%s</a>',
                esc_url(get_permalink($auteur->ID)),
                $name
            );
        }, $auteurs);

        printf(
            '<p class="article-auteurs %s">%s%s</p>',
            esc_attr($args['class']),
            esc_html($args['prefix']),
            ad_join_names($names) // deja echappe
        );
    }
}

if (!function_exists('ad_get_auteur_article_ids')) {
    /**
     * Ids des articles publies d'un·e ou plusieurs auteur·rices.
     *
     * La relation est portee par le champ ACF `auteurs` de l'article
     * (tableau serialise d'IDs) : on interroge donc en LIKE '"ID"'.
     *
     * @param int|int[] $auteur_ids
     * @return int[]
     */
    function ad_get_auteur_article_ids($auteur_ids) {
        $auteur_ids = array_filter(array_map('intval', (array) $auteur_ids));

        if (empty($auteur_ids)) {
            return [];
        }

        $meta_query = ['relation' => 'OR'];

        foreach ($auteur_ids as $auteur_id) {
            $meta_query[] = [
                'key'     => 'auteurs',
                'value'   => '"' . $auteur_id . '"',
                'compare' => 'LIKE',
            ];
        }

        return get_posts([
            'post_type'        => 'post',
            'post_status'      => 'publish',
            'posts_per_page'   => -1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
            'suppress_filters' => true,
            'meta_query'       => $meta_query,
        ]);
    }
}

if (!function_exists('ad_auteur_sort_key')) {
    /**
     * Cle de tri alphabetique d'un·e auteur·rice.
     *
     * Champ ACF "nom_tri" s'il est renseigne, sinon le dernier mot du nom
     * ("Jeanne Dupont" -> "Dupont").
     *
     * @param int $auteur_id
     * @return string
     */
    function ad_auteur_sort_key($auteur_id) {
        $key = function_exists('get_field') ? trim((string) get_field('nom_tri', $auteur_id)) : '';

        if ($key === '') {
            $parts = preg_split('/\s+/u', trim(get_the_title($auteur_id)));
            $key   = (string) end($parts);
        }

        return function_exists('moc_normalize') ? moc_normalize($key) : remove_accents(mb_strtolower($key));
    }
}

if (!function_exists('ad_count_articles_by_auteur')) {
    /**
     * Nombre d'articles publies par auteur·rice, en une seule requete.
     *
     * @return array auteur_id => int
     */
    function ad_count_articles_by_auteur() {
        global $wpdb;

        $values = $wpdb->get_col(
            "SELECT pm.meta_value
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = 'auteurs'
             AND p.post_type = 'post'
             AND p.post_status = 'publish'"
        );

        $counts = [];

        foreach ($values as $value) {
            $ids = maybe_unserialize($value);
            foreach (array_unique(array_map('intval', (array) $ids)) as $id) {
                if ($id > 0) {
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }
}

if (!function_exists('ad_get_auteurs_grouped')) {
    /**
     * Tou·tes les auteur·rices publie·es, triees et groupees par lettre.
     *
     * @return array lettre => [ ['post' => WP_Post, 'count' => int], ... ]
     */
    function ad_get_auteurs_grouped() {
        $auteurs = get_posts([
            'post_type'      => 'auteur',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        $counts = ad_count_articles_by_auteur();
        $rows   = [];

        foreach ($auteurs as $auteur) {
            $rows[] = [
                'post'  => $auteur,
                'key'   => ad_auteur_sort_key($auteur->ID) . ' ' . moc_normalize_safe(get_the_title($auteur->ID)),
                'count' => $counts[$auteur->ID] ?? 0,
            ];
        }

        usort($rows, function ($a, $b) {
            return strcmp($a['key'], $b['key']);
        });

        $groups = [];

        foreach ($rows as $row) {
            $letter = strtoupper(substr($row['key'], 0, 1));
            if (!preg_match('/[A-Z]/', $letter)) {
                $letter = '#';
            }
            $groups[$letter][] = $row;
        }

        return $groups;
    }
}

if (!function_exists('moc_normalize_safe')) {
    function moc_normalize_safe($str) {
        return function_exists('moc_normalize') ? moc_normalize((string) $str) : remove_accents(mb_strtolower((string) $str));
    }
}

/**
 * Archive des auteur·rices : tout sur une seule page.
 */
add_action('pre_get_posts', function ($query) {
    if (is_admin() || !$query->is_main_query() || !$query->is_post_type_archive('auteur')) {
        return;
    }

    $query->set('posts_per_page', -1);
    $query->set('orderby', 'title');
    $query->set('order', 'ASC');
});

/* ─────────────────────────────────────────────
 * Revue (numero) d'un article
 * ───────────────────────────────────────────── */

if (!function_exists('ad_numero_parution_label')) {
    /**
     * "Octobre 2026" : date de parution de la revue (repli : date du post).
     */
    function ad_numero_parution_label($numero_id, $format = 'F Y') {
        $date = function_exists('ad_numero_reference_date')
            ? ad_numero_reference_date($numero_id)
            : get_the_date('Y-m-d', $numero_id);

        return $date ? ucfirst(date_i18n($format, strtotime($date))) : '';
    }
}

if (!function_exists('ad_get_article_numero')) {
    /**
     * Revue publiee a laquelle appartient un article, ou null.
     */
    function ad_get_article_numero($post_id) {
        $numero = function_exists('get_field') ? get_field('numero', $post_id) : null;

        if (is_array($numero)) {
            $numero = reset($numero);
        }

        $numero = $numero instanceof WP_Post ? $numero : get_post((int) $numero);

        return ($numero instanceof WP_Post && $numero->post_type === 'numero' && $numero->post_status === 'publish')
            ? $numero
            : null;
    }
}

if (!function_exists('ad_render_article_numero')) {
    /**
     * Lien vers la revue de l'article : [icone] Democratie n°105 · Habiter dignement
     */
    function ad_render_article_numero($post_id, $class = '', $with_title = true) {
        $numero = ad_get_article_numero($post_id);

        if (!$numero) {
            return;
        }

        $number = function_exists('get_field') ? get_field('numero_numero', $numero->ID) : '';
        $label  = $number !== '' && $number !== null ? 'Revue n°' . $number : 'Revue';

        printf(
            '<a href="%s" class="article-numero %s"><span class="material-symbols-outlined" aria-hidden="true">menu_book</span><span class="article-numero__label">%s</span>%s</a>',
            esc_url(get_permalink($numero->ID)),
            esc_attr($class),
            esc_html($label),
            $with_title ? '<span class="article-numero__title">' . esc_html(get_the_title($numero->ID)) . '</span>' : ''
        );
    }
}

/* ─────────────────────────────────────────────
 * Articles lies (single article)
 * ───────────────────────────────────────────── */

if (!function_exists('ad_get_related_article_ids')) {
    /**
     * Articles lies d'un article, selon le champ `related_mode` :
     *  - default  : les $count derniers articles des memes thematiques
     *               (thematiques principales + leurs sous-thematiques)
     *  - custom   : les articles choisis dans `related_articles` (ordre conserve)
     *  - disabled : aucun
     *
     * @return int[]
     */
    function ad_get_related_article_ids($post_id, $count = 3) {
        $mode = function_exists('get_field') ? (get_field('related_mode', $post_id) ?: 'default') : 'default';

        if ($mode === 'disabled') {
            return [];
        }

        if ($mode === 'custom') {
            $ids = (array) get_field('related_articles', $post_id);
            return array_values(array_filter(array_map('intval', $ids), function ($id) use ($post_id) {
                return $id && $id !== (int) $post_id && get_post_status($id) === 'publish';
            }));
        }

        // default : memes thematiques
        $scope = [];
        foreach (ad_get_main_thematiques($post_id) as $thematique) {
            $scope = array_merge($scope, function_exists('ad_thematique_scope_ids')
                ? ad_thematique_scope_ids($thematique->ID)
                : [$thematique->ID]);
        }
        $scope = array_values(array_unique(array_map('intval', $scope)));

        if (empty($scope)) {
            return [];
        }

        $meta_query = ['relation' => 'OR'];
        foreach ($scope as $id) {
            $meta_query[] = ['key' => 'thematiques', 'value' => '"' . $id . '"', 'compare' => 'LIKE'];
        }

        return get_posts([
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => $count,
            'post__not_in'   => [(int) $post_id],
            'orderby'        => 'date',
            'order'          => 'DESC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_query'     => $meta_query,
        ]);
    }
}

/* ─────────────────────────────────────────────
 * Formats (podcast / debat)
 * ───────────────────────────────────────────── */

if (!function_exists('ad_article_format_definitions')) {
    /**
     * Formats disponibles. "icon" = nom d'une icone Material Symbols.
     */
    function ad_article_format_definitions() {
        return apply_filters('ad_article_format_definitions', [
            'podcast' => ['label' => 'Podcast', 'icon' => 'podcasts'],
            'debat'   => ['label' => 'Débat',   'icon' => 'forum'],
        ]);
    }
}

if (!function_exists('ad_get_article_formats')) {
    /**
     * Formats coches sur un article.
     *
     * @param int $post_id
     * @return array slug => ['label' => string, 'icon' => string]
     */
    function ad_get_article_formats($post_id) {
        $selected = function_exists('get_field') ? get_field('formats', $post_id) : null;

        if (empty($selected)) {
            return [];
        }

        $definitions = ad_article_format_definitions();
        $formats     = [];

        foreach ((array) $selected as $value) {
            $slug = is_array($value) ? ($value['value'] ?? '') : (string) $value;

            if (isset($definitions[$slug])) {
                $formats[$slug] = $definitions[$slug];
            }
        }

        return $formats;
    }
}

if (!function_exists('ad_render_article_formats')) {
    /**
     * Affiche les icones de format d'un article.
     *
     * @param int    $post_id
     * @param string $variant 'card' (pastilles sur l'image) | 'hero' (pastille + libelle) | 'inline'
     */
    function ad_render_article_formats($post_id, $variant = 'card') {
        $formats = ad_get_article_formats($post_id);

        if (empty($formats)) {
            return;
        }

        echo '<div class="article-formats autoscale article-formats--' . esc_attr($variant) . '">';

        foreach ($formats as $slug => $format) {
            printf(
                '<span class="article-format article-format--%1$s" title="%2$s"><span class="material-symbols-outlined" aria-hidden="true">%3$s</span><span class="%4$s">%2$s</span></span>',
                esc_attr($slug),
                esc_html($format['label']),
                esc_html($format['icon']),
                $variant === 'hero' ? 'article-format__label' : 'article-format__sr'
            );
        }

        echo '</div>';
    }
}


/* ─────────────────────────────────────────────
 * Numero : "Dans ce numero", liseuse, PDF
 * ───────────────────────────────────────────── */

if (!function_exists('ad_numero_dans_ce_numero_short')) {
    /**
     * Version raccourcie du "Dans ce numero" (500 signes par defaut).
     * Champ manuel `dans_ce_numero_court` s'il est renseigne, sinon extrait
     * du texte complet, coupe a la fin d'un mot.
     *
     * @return array{text:string,truncated:bool}
     */
    function ad_numero_dans_ce_numero_short($numero_id, $limit = 500) {
        $manual = '';
        $full   = trim(wp_strip_all_tags((string) get_field('dans_ce_numero', $numero_id)));
        $full   = trim(preg_replace('/\s+/u', ' ', $full));

        if ($manual !== '') {
            return ['text' => $manual, 'truncated' => $full !== '' && $full !== $manual];
        }

        if (mb_strlen($full) <= $limit) {
            return ['text' => $full, 'truncated' => false];
        }

        $cut  = mb_substr($full, 0, $limit);
        $last = mb_strrpos($cut, ' ');
        $cut  = $last ? mb_substr($cut, 0, $last) : $cut;

        return ['text' => rtrim($cut, " ,;:.-") . '…', 'truncated' => true];
    }
}

if (!function_exists('ad_get_article_liseuse')) {
    /**
     * Lien liseuse d'un article : le sien, sinon celui de son numero.
     *
     * @return array|null Tableau ACF link (url, title, target) ou null
     */
    function ad_get_article_liseuse($post_id) {
        $own = function_exists('get_field') ? get_field('liseuse_article', $post_id) : null;
        if (!empty($own['url'])) {
            return $own;
        }

        $numero = function_exists('ad_get_article_numero') ? ad_get_article_numero($post_id) : null;
        if ($numero) {
            $link = get_field('liseuse', $numero->ID);
            if (!empty($link['url'])) {
                return $link;
            }
        }

        return null;
    }
}

if (!function_exists('ad_get_numero_article_ids')) {
    /**
     * Articles publies d'un numero, dans l'ordre saisi dans le champ "Articles du numero".
     *
     * @return int[]
     */
    function ad_get_numero_article_ids($numero_id) {
        $articles = function_exists('get_field') ? get_field('articles', $numero_id) : null;
        $ids      = [];

        foreach ((array) $articles as $article) {
            $id = $article instanceof WP_Post ? $article->ID : (int) $article;
            if ($id > 0 && get_post_type($id) === 'post' && get_post_status($id) === 'publish') {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }
}


if (!function_exists('ad_get_article_chapo')) {
    /**
     * Chapeau d'un article : champ `chapo`, sinon extrait WordPress.
     */
    function ad_get_article_chapo($post_id) {
        $chapo = function_exists('get_field') ? trim((string) get_field('chapo', $post_id)) : '';

        if ($chapo === '') {
            $chapo = trim(wp_strip_all_tags((string) get_post_field('post_excerpt', $post_id)));
        }

        return $chapo;
    }
}


if (!function_exists('ad_half_text')) {
    /**
     * Raccourcit un texte de moitie (coupe sur un mot entier, ajoute « … »).
     * Les textes tres courts (< 80 caracteres) sont laisses tels quels.
     */
    function ad_half_text($text) {
        $text = trim((string) $text);
        $len  = mb_strlen($text);
        if ($len < 80) {
            return $text;
        }
        $cut = mb_substr($text, 0, (int) ceil($len / 2));
        // Termine sur un mot entier : on retire le mot coupe en fin de texte
        if (!preg_match('/\s/u', mb_substr($text, mb_strlen($cut), 1))) {
            $cut = preg_replace('/\s+\S*$/u', '', $cut);
        }
        return rtrim($cut, " \t\n\r,;:.-–—") . '…';
    }
}

if (!function_exists('ad_get_numero_related_ids')) {
    /**
     * Numeros "Pour aller plus loin" : uniquement ceux choisis dans le champ
     * `numeros_lies` du backoffice (pas de selection automatique).
     *
     * @return int[]
     */
    function ad_get_numero_related_ids($numero_id, $limit = 6) {
        $ids = [];
        foreach ((array) get_field('numeros_lies', $numero_id) as $item) {
            $id = $item instanceof WP_Post ? $item->ID : (int) $item;
            if ($id > 0 && $id !== (int) $numero_id && get_post_type($id) === 'numero' && get_post_status($id) === 'publish') {
                $ids[] = $id;
            }
        }

        return array_slice(array_values(array_unique($ids)), 0, $limit);
    }
}


if (!function_exists('ad_numero_image')) {
    /**
     * Image d'une revue.
     * Image longue (home, pages liste, page de la revue), puis image mise en avant en repli.
     * Le parametre $context est conserve pour compatibilite ('home' : image mise en avant uniquement).
     *
     * @return string HTML <img> ou chaine vide
     */
    function ad_numero_image($numero_id, $context = 'list', $attrs = [], $size = 'large') {
        $thumb_id = 0;

        if ($context !== 'home') {
            $long = function_exists('get_field') ? get_field('image_longue', $numero_id) : null;
            if (is_array($long) && !empty($long['ID'])) {
                $thumb_id = (int) $long['ID'];
            } elseif (is_numeric($long)) {
                $thumb_id = (int) $long;
            }
        }

        if (!$thumb_id) {
            $thumb_id = (int) get_post_thumbnail_id($numero_id);
        }

        return $thumb_id ? wp_get_attachment_image($thumb_id, $size, false, $attrs) : '';
    }
}


/* ─────────────────────────────────────────────
 * Home : articles a la une
 * ───────────────────────────────────────────── */

if (!function_exists('ad_get_home_featured_article_ids')) {
    /**
     * Articles affiches a cote de la revue a la une sur la home.
     *
     * - Auto (champ `articles_une_auto` actif, par defaut) : articles du numero
     *   a la une, dans l'ordre du sommaire (champ "Articles du numero"), avec
     *   repli sur les articles dont le champ `numero` pointe vers ce numero.
     * - Custom : relation `articles_une` (4 max). Vide -> repli sur l'auto.
     *
     * @param int|null $numero_id Numero a la une (dernier numero publie)
     * @param int|null $page_id   Page Home (defaut : page courante)
     * @param int      $limit
     * @return int[]
     */
    function ad_get_home_featured_article_ids($numero_id, $page_id = null, $limit = 4) {
        $page_id = $page_id ?: get_the_ID();
        $auto    = function_exists('get_field') ? get_field('articles_une_auto', $page_id) : true;
        // Jamais enregistre (null) = auto par defaut
        $auto    = ($auto === null || $auto === '') ? true : (bool) $auto;

        $is_published_post = function ($id) {
            return $id > 0 && get_post_type($id) === 'post' && get_post_status($id) === 'publish';
        };

        if (!$auto) {
            $custom = function_exists('get_field') ? (array) get_field('articles_une', $page_id) : [];
            $ids    = [];
            foreach ($custom as $item) {
                $id = $item instanceof WP_Post ? $item->ID : (int) $item;
                if ($is_published_post($id)) {
                    $ids[] = $id;
                }
            }
            $ids = array_values(array_unique($ids));
            if (!empty($ids)) {
                return array_slice($ids, 0, $limit);
            }
        }

        if (!$numero_id) {
            return [];
        }

        $ids = function_exists('ad_get_numero_article_ids') ? ad_get_numero_article_ids($numero_id) : [];

        if (empty($ids)) {
            $ids = get_posts([
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => $limit,
                'fields'         => 'ids',
                'orderby'        => 'date',
                'order'          => 'DESC',
                'meta_query'     => [[
                    'key'   => 'numero',
                    'value' => (int) $numero_id,
                ]],
            ]);
        }

        return array_slice(array_map('intval', $ids), 0, $limit);
    }
}

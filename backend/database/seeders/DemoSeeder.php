<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\DiscoveryCollection;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Données de démonstration : vendeurs fictifs, articles dans chaque catégorie et collections Explore.
 *
 * Idempotent (peut être relancé sans créer de doublons) et à lancer à la demande :
 *   php artisan db:seed --class=DemoSeeder
 * ou en production en mettant SEED_DEMO_DATA=true (voir docker/start.sh).
 *
 * Les comptes vendeurs reçoivent un mot de passe aléatoire inconnu : on ne peut pas s'y connecter.
 * Les images sont des photos de substitution (picsum.photos), pas des photos réelles des articles.
 */
class DemoSeeder extends Seeder
{
    /** [nom, email, téléphone, ville, commune] */
    private const SELLERS = [
        ['Aïcha Traoré', 'demo.aicha@flipit.test', '+2250700000101', 'Abidjan', 'Cocody'],
        ['Kouamé Yao', 'demo.kouame@flipit.test', '+2250700000102', 'Abidjan', 'Yopougon'],
        ['Fatou Diallo', 'demo.fatou@flipit.test', '+2250700000103', 'Abidjan', 'Marcory'],
        ['Serge Koffi', 'demo.serge@flipit.test', '+2250700000104', 'Abidjan', 'Plateau'],
        ['Mariam Ouattara', 'demo.mariam@flipit.test', '+2250700000105', 'Bouaké', null],
    ];

    /**
     * [titre, catégorie, prix XOF, état, taille, marque, vendeur (index), mots-clés, likes, âge en jours, description]
     */
    private const ITEMS = [
        // Mode Homme
        ["Veste en jean Levi's vintage", 'mode-homme', 18000, 'good', 'L', "Levi's", 0, ['vintage', '90s', 'jean'], 14, 9, 'Véritable veste 90s, coupe ample, très peu portée.'],
        ['Chemise en wax manches courtes', 'mode-homme', 7500, 'like_new', 'M', null, 1, ['wax', 'africain'], 6, 2, 'Motifs wax colorés, tissu 100 % coton.'],
        ['Polo Lacoste bleu marine', 'mode-homme', 12000, 'like_new', 'L', 'Lacoste', 3, ['polo', 'lacoste'], 3, 4, 'Polo classique, aucune trace d’usure.'],
        ['Pantalon cargo kaki', 'mode-homme', 9000, 'good', '42', null, 1, ['cargo', 'streetwear'], 2, 6, 'Nombreuses poches, très confortable.'],
        ['Maillot des Éléphants', 'mode-homme', 15000, 'new_with_tags', 'L', 'Puma', 3, ['maillot', 'football'], 11, 1, 'Maillot officiel, jamais porté, étiquettes présentes.'],
        ['Costume deux pièces gris', 'mode-homme', 35000, 'like_new', '50', 'Zara', 0, ['costume', 'cérémonie'], 4, 7, 'Porté une seule fois pour un mariage.'],
        // Mode Femme
        ['Robe longue en wax', 'mode-femme', 14000, 'new_with_tags', 'M', null, 2, ['wax', 'robe', 'africain'], 9, 1, 'Coupe évasée, cousue main par une couturière de Treichville.'],
        ['Sac à main en cuir marron', 'mode-femme', 22000, 'good', null, null, 0, ['cuir', 'sac'], 7, 5, 'Cuir véritable, deux compartiments et une poche zippée.'],
        ['Jupe plissée vintage', 'mode-femme', 6000, 'good', 'S', null, 2, ['vintage', '90s', 'jupe'], 5, 8, 'Jupe plissée années 90, taille élastique.'],
        ['Ensemble pagne trois pièces', 'mode-femme', 25000, 'like_new', 'Unique', null, 2, ['pagne', 'africain', 'cérémonie'], 12, 3, 'Haut, jupe et foulard assortis.'],
        ['Blazer beige', 'mode-femme', 11000, 'like_new', 'M', 'Mango', 3, ['blazer', 'bureau'], 2, 6, 'Parfait pour le bureau, doublure intacte.'],
        ['Jean taille haute', 'mode-femme', 8500, 'good', '38', null, 4, ['jean', 'taille-haute'], 3, 10, 'Coupe droite, bleu délavé.'],
        // Chaussures
        ['Nike Air Max 90', 'chaussures', 28000, 'like_new', '43', 'Nike', 1, ['sneakers', '90s', 'nike'], 18, 2, 'Portées quelques fois, semelles propres.'],
        ['Adidas Stan Smith', 'chaussures', 20000, 'good', '41', 'Adidas', 0, ['sneakers', 'vintage', 'adidas'], 10, 4, 'Cuir blanc, légères traces sur le talon.'],
        ['Converse Chuck Taylor noires', 'chaussures', 12000, 'good', '40', 'Converse', 3, ['sneakers', 'converse'], 6, 7, 'Montantes, lacets neufs.'],
        ['Sandales en cuir artisanales', 'chaussures', 6500, 'new_with_tags', '39', null, 4, ['cuir', 'artisanal'], 4, 3, 'Fabriquées à Bouaké, cuir tanné naturel.'],
        ['Mocassins homme en cuir', 'chaussures', 16000, 'like_new', '44', null, 3, ['cuir', 'cérémonie'], 3, 5, 'Cuir souple, semelle antidérapante.'],
        ['Puma Suede vintage', 'chaussures', 9500, 'fair', '42', 'Puma', 1, ['sneakers', 'vintage', '90s', 'puma'], 5, 9, 'Daim usé mais authentique, un vrai look rétro.'],
        // Tech & Gadgets
        ['iPhone 11 64 Go', 'tech-gadgets', 165000, 'good', null, 'Apple', 3, ['iphone', 'smartphone'], 20, 2, 'Batterie à 84 %, écran sans rayure, débloqué tout opérateur.'],
        ['Écouteurs Bluetooth JBL', 'tech-gadgets', 14000, 'new_with_tags', null, 'JBL', 0, ['audio', 'bluetooth'], 8, 1, 'Neufs sous emballage, autonomie 20 heures.'],
        ['Manette PS4', 'tech-gadgets', 17000, 'like_new', null, 'Sony', 1, ['gaming', 'playstation'], 7, 4, 'Fonctionne parfaitement, câble inclus.'],
        ['Batterie externe 20 000 mAh', 'tech-gadgets', 8000, 'like_new', null, 'Anker', 2, ['batterie', 'accessoire'], 5, 6, 'Charge un téléphone cinq fois.'],
        ['Clavier mécanique', 'tech-gadgets', 19000, 'good', null, null, 3, ['gaming', 'clavier'], 4, 8, 'Switchs rouges, rétroéclairage RVB.'],
        // Maison & Déco
        ['Lampe de chevet en bois', 'maison-deco', 5500, 'new_with_tags', null, null, 2, ['lampe', 'bois', 'déco'], 3, 2, 'Fabrication artisanale, abat-jour en lin.'],
        ['Lot de six verres', 'maison-deco', 4500, 'like_new', null, null, 4, ['verres', 'cuisine'], 1, 5, 'Verres à pied, aucun éclat.'],
        ['Tapis berbère 160 x 230', 'maison-deco', 30000, 'good', null, null, 0, ['tapis', 'berbère'], 6, 11, 'Laine épaisse, motifs géométriques.'],
        ['Vase en terre cuite', 'maison-deco', 3500, 'new_with_tags', null, null, 2, ['vase', 'artisanal', 'déco'], 2, 3, 'Pièce unique, faite à la main.'],
        ['Cadre photo en bois', 'maison-deco', 2500, 'like_new', null, null, 4, ['cadre', 'déco'], 0, 9, 'Format 30 x 40 cm, avec vitre.'],
        // Beauté
        ['Parfum Sauvage 100 ml', 'beaute', 45000, 'like_new', null, 'Dior', 3, ['parfum', 'homme'], 13, 3, 'Flacon presque plein, authentique avec boîte.'],
        ['Palette de maquillage', 'beaute', 7000, 'new_with_tags', null, null, 2, ['maquillage', 'palette'], 5, 2, 'Douze teintes chaudes, jamais utilisée.'],
        ['Fer à lisser professionnel', 'beaute', 9500, 'good', null, null, 4, ['cheveux', 'lisseur'], 3, 7, 'Plaques céramique, réglage de température.'],
        ['Beurre de karité bio 250 ml', 'beaute', 3000, 'new_with_tags', null, null, 4, ['karité', 'bio', 'soin'], 8, 1, 'Pur karité du nord de la Côte d’Ivoire.'],
    ];

    public function run(): void
    {
        $this->call(CategorySeeder::class);

        $sellers = collect(self::SELLERS)->map(fn (array $s) => User::firstOrCreate(
            ['email' => $s[1]],
            [
                'full_name' => $s[0],
                'phone' => $s[2],
                'city' => $s[3],
                'commune' => $s[4],
                // mot de passe aléatoire inconnu : ces comptes servent à publier des articles, pas à se connecter
                'password_hash' => Str::random(40),
            ],
        ));

        $categories = Category::pluck('id', 'slug');

        foreach (self::ITEMS as [$title, $category, $price, $condition, $size, $brand, $sellerIndex, $tags, $likes, $ageDays, $description]) {
            $seller = $sellers[$sellerIndex];
            $slug = Str::slug($title);

            Item::unguarded(fn () => Item::firstOrCreate(
                ['seller_id' => $seller->id, 'title' => $title],
                [
                    'category_id' => $categories[$category],
                    'description' => $description,
                    'price' => $price,
                    'currency' => 'XOF',
                    'condition' => $condition,
                    'size' => $size,
                    'brand' => $brand,
                    'city' => $seller->city,
                    'commune' => $seller->commune,
                    'status' => 'available',
                    'tags' => $tags,
                    'images' => [[
                        'public_id' => "demo/{$slug}",
                        'thumb_url' => "https://picsum.photos/seed/{$slug}/600/750",
                        'full_url' => "https://picsum.photos/seed/{$slug}/1200/1500",
                    ]],
                    'likes_count' => $likes,
                    'created_at' => now()->subDays($ageDays),
                    'updated_at' => now()->subDays($ageDays),
                ],
            ));
        }

        $this->seedCategoryCovers($categories);
        $this->seedCollections($categories);
    }

    /** Photos de couverture pour la grille Explore (uniquement si la catégorie n'en a pas déjà une). */
    private function seedCategoryCovers($categories): void
    {
        foreach ($categories as $slug => $id) {
            Category::where('id', $id)->whereNull('cover_image_url')
                ->update(['cover_image_url' => "https://picsum.photos/seed/cat-{$slug}/600/400"]);
        }
    }

    private function seedCollections($categories): void
    {
        $collections = [
            [
                'slug' => 'pepites-10000',
                'title' => 'Pépites à moins de 10 000 FCFA',
                'subtitle' => 'Les bons plans du moment',
                'theme_color' => '#7c3aed',
                'filter_rules' => ['max_price' => 10000],
            ],
            [
                'slug' => 'vintage-90s-abidjan',
                'title' => 'Vintage 90s Abidjan',
                'subtitle' => 'Les trouvailles rétro',
                'theme_color' => '#0f766e',
                'filter_rules' => ['tags' => ['vintage', '90s']],
            ],
            [
                'slug' => 'sneakers-addict',
                'title' => 'Sneakers Addict',
                'subtitle' => 'Pour les fans de baskets',
                'theme_color' => '#e11d48',
                'filter_rules' => ['category_ids' => [$categories['chaussures']], 'tags' => ['sneakers']],
            ],
        ];

        foreach ($collections as $index => $collection) {
            DiscoveryCollection::firstOrCreate(
                ['slug' => $collection['slug']],
                $collection + [
                    'banner_image_url' => "https://picsum.photos/seed/banner-{$collection['slug']}/800/400",
                    'is_featured' => true,
                    'sort_order' => $index + 1,
                ],
            );
        }
    }
}

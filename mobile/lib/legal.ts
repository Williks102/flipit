/**
 * Textes légaux affichés dans l'application. Version à synchroniser avec `config('flipit.terms_version')` côté API.
 * ⚠ Rédigés comme base de travail : à faire relire par un juriste (droit ivoirien, protection des données) avant le lancement public.
 */
export interface LegalSection {
  title: string;
  body: string;
}

export const TERMS: LegalSection[] = [
  { title: '1. Objet', body: 'Flip’it est une plateforme qui met en relation des particuliers pour acheter et vendre des articles d’occasion. Flip’it n’est pas vendeur des articles : le contrat de vente est conclu entre l’acheteur et le vendeur.' },
  { title: '2. Compte', body: 'Vous devez avoir 18 ans ou plus et fournir des informations exactes. Vous êtes responsable de la confidentialité de votre mot de passe et de l’activité de votre compte. Un compte par personne.' },
  { title: '3. Articles interdits et comportement', body: 'Il est interdit de proposer des articles contrefaits, volés, dangereux ou dont la vente est illégale, de tromper les autres membres, de les harceler, ou de contourner le paiement sécurisé. Tout membre peut signaler un article ou un utilisateur ; l’équipe peut retirer un article, suspendre ou fermer un compte.' },
  { title: '4. Paiement sécurisé (séquestre)', body: 'Le paiement est encaissé par Flip’it et conservé en séquestre. Le vendeur est crédité lorsque l’acheteur lui communique le code PIN à la remise de l’article. L’acheteur paie des frais de protection acheteur en plus du prix. Ne payez jamais en dehors de l’application : vous perdriez la protection.' },
  { title: '5. Remise, litiges et remboursements', body: 'En cas de problème, l’acheteur ou le vendeur peut signaler un litige : la remise est suspendue et l’équipe tranche, en remboursant l’acheteur (totalement ou partiellement) ou en libérant le paiement au vendeur. Seule l’équipe Flip’it décide des remboursements.' },
  { title: '6. Retraits', body: 'Les gains des vendeurs sont versés dans un portefeuille puis retirables par Mobile Money, après validation par l’équipe. Des frais ou délais du prestataire de paiement peuvent s’appliquer.' },
  { title: '7. Avis et badge « vérifié »', body: 'Après une vente terminée, acheteur et vendeur peuvent se noter une fois. Le badge « vérifié » indique qu’une pièce d’identité a été contrôlée par l’équipe ; il ne garantit pas la qualité des articles.' },
  { title: '8. Suppression du compte', body: 'Vous pouvez supprimer votre compte depuis votre profil, sauf si un solde, un retrait ou une vente est en cours. Les commandes terminées sont conservées sans vos données personnelles lorsque la loi l’impose.' },
  { title: '9. Responsabilité', body: 'Flip’it met tout en œuvre pour sécuriser les transactions mais ne peut garantir l’exactitude des annonces. Sa responsabilité est limitée aux montants conservés en séquestre pour la commande concernée, dans la mesure permise par la loi.' },
  { title: '10. Modification et contact', body: 'Ces conditions peuvent évoluer ; vous serez informé des changements importants. Pour toute question : contactez l’équipe depuis l’application.' },
];

export const PRIVACY: LegalSection[] = [
  { title: 'Données collectées', body: 'Nom, e-mail, téléphone, ville/commune, photo de profil, articles publiés, messages, commandes, avis, informations de retrait Mobile Money, jeton de notification et, pour le badge « vérifié », une photo de pièce d’identité.' },
  { title: 'Pourquoi', body: 'Faire fonctionner le service (compte, articles, messages, paiements, remises), sécuriser les transactions, prévenir la fraude, répondre aux signalements et vous envoyer des notifications utiles.' },
  { title: 'Pièce d’identité', body: 'La photo est stockée en accès privé, consultée uniquement par l’équipe pour vérifier votre identité, puis supprimée dès la décision (acceptée ou refusée). Seul le badge « vérifié » est conservé.' },
  { title: 'Partage', body: 'Votre nom, photo, ville, note et avis sont visibles des autres membres. Vos données sont transmises à nos prestataires techniques (hébergement, stockage des images, paiement Paystack / FeexPay, notifications) uniquement pour fournir le service.' },
  { title: 'Durée de conservation', body: 'Tant que votre compte est actif. À la suppression, vos données personnelles sont effacées ou anonymisées ; les données de transaction peuvent être conservées le temps requis par les obligations légales et comptables.' },
  { title: 'Vos droits', body: 'Vous pouvez consulter et corriger vos informations depuis votre profil, et supprimer votre compte (Profil → Supprimer mon compte). Pour toute demande liée à vos données, contactez l’équipe.' },
  { title: 'Sécurité', body: 'Connexion chiffrée, mots de passe protégés, accès administrateur journalisé. Aucun système n’étant infaillible, signalez-nous toute anomalie.' },
];

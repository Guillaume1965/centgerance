<?php
/**
 * Page « À propos / Soutenir le projet ».
 *
 * Présente le plugin, sa licence, et propose des canaux de don à l'auteur
 * (TWINT QR statique, PayPal.me). Les liens sont configurables via les
 * constantes GERANCE_DONATE_* du fichier principal.
 *
 * @package CentGerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">À propos — <?php echo esc_html( GERANCE_BRAND_NAME ); ?></h2>
    <span class="badge bg-secondary">v<?php echo esc_html( GERANCE_VERSION ); ?></span>
</div>

<div class="row g-3">

    <!-- Présentation -->
    <div class="col-md-8">
        <div class="card mb-3">
            <div class="card-body">
                <h3 class="h5">
                    <strong><?php echo esc_html( GERANCE_BRAND_NAME ); ?></strong>
                    — <em><?php echo esc_html( GERANCE_BRAND_TAGLINE ); ?></em>
                </h3>
                <p>
                    Plugin WordPress libre et gratuit destiné aux propriétaires suisses qui veulent
                    gérer eux-mêmes leur(s) bien(s) immobilier(s) sans passer par une régie professionnelle.
                </p>
                <p class="text-muted small mb-0">
                    Confier la gestion d'un immeuble à une régie coûte typiquement entre 4 % et 8 %
                    des revenus locatifs annuels. <strong>100gérance = sans gérance.</strong>
                </p>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><strong>Fonctionnalités</strong></div>
            <div class="card-body">
                <ul class="mb-0">
                    <li><strong>Référentiel</strong> : immeubles, biens, locataires, fournisseurs, clés de répartition</li>
                    <li><strong>Baux</strong> : génération de bail libre A4 (Art. 253 ss CO, 17 clauses configurables), téléversement du PDF signé, suivi des avenants</li>
                    <li><strong>QR-factures Swiss QR-bill v2.2</strong> : émission unitaire ou en batch</li>
                    <li><strong>Encaissements</strong> : saisie manuelle ou import CAMT 053 (ISO 20022) avec rapprochement automatique</li>
                    <li><strong>Factures fournisseurs</strong> : imputations multi-lignes, ventilation par clés de répartition</li>
                    <li><strong>Décomptes annuels</strong> avec calcul prorata temporis et régularisation</li>
                    <li><strong>Tableau de bord financier</strong> et compte d'exploitation</li>
                    <li><strong>21 lettres-types</strong> conformes au droit suisse</li>
                    <li><strong>Dossiers sinistres</strong> avec pièces jointes</li>
                    <li><strong>Export Excel</strong> pour le fiscaliste</li>
                </ul>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><strong>Licence</strong></div>
            <div class="card-body">
                <p class="mb-2">
                    <?php echo esc_html( GERANCE_BRAND_NAME ); ?> est un logiciel libre distribué sous licence
                    <strong>GPL v2 ou ultérieure</strong>.
                </p>
                <p class="mb-2 small text-muted">
                    Vous pouvez librement l'utiliser, l'étudier, le modifier, le redistribuer (modifié ou non),
                    à condition de respecter les termes de la GPL.
                </p>
                <p class="mb-0">
                    <a href="https://www.gnu.org/licenses/gpl-2.0.html" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-file-text"></i> Texte complet GPL v2
                    </a>
                </p>
            </div>
        </div>

        <div class="card mb-3 border-warning">
            <div class="card-header bg-warning bg-opacity-25"><strong>⚠ Mises en garde juridiques</strong></div>
            <div class="card-body">
                <p class="small mb-2">
                    Ce plugin propose des modèles de courriers et des baux types conformes au droit suisse fédéral
                    (Code des obligations, Art. 253 ss CO ; LCA ; CPC). Cependant :
                </p>
                <ul class="small mb-2">
                    <li>Le droit du bail varie selon les cantons (notamment pour les formules officielles de résiliation et de hausse de loyer, Art. 266l al. 2 CO).</li>
                    <li>Les modèles fournis sont des points de départ et doivent être adaptés à votre situation.</li>
                    <li>En cas de litige ou de doute, consultez un avocat spécialisé en droit immobilier.</li>
                </ul>
                <p class="small text-muted mb-0">
                    L'auteur du plugin décline toute responsabilité quant aux conséquences juridiques découlant
                    de l'utilisation des modèles.
                </p>
            </div>
        </div>
    </div>

    <!-- Sidebar don + auteur -->
    <div class="col-md-4">

        <?php
        $has_paypal = ! empty( GERANCE_DONATE_PAYPAL_URL );
        $has_twint  = ! empty( GERANCE_DONATE_TWINT_QR_URL );
        $has_page   = ! empty( GERANCE_DONATE_PAGE_URL );

        if ( $has_paypal || $has_twint || $has_page ) :
        ?>
        <div class="card mb-3 border-success">
            <div class="card-header bg-success bg-opacity-10">
                <strong><i class="bi bi-heart-fill text-danger"></i> Soutenir le projet</strong>
            </div>
            <div class="card-body">
                <p class="small">
                    Le plugin est <strong>gratuit</strong> et le restera. Si toutefois il vous aide à éviter
                    des frais de régie et que vous souhaitez encourager son développement, vous pouvez faire un don.
                </p>
                <p class="small text-muted">
                    Aucun montant suggéré : ce que vous estimez juste.
                </p>

                <?php if ( $has_twint ) : ?>
                    <div class="text-center mb-3 p-3" style="background:#fff; border:1px solid #e2e8f0; border-radius:6px;">
                        <div class="small fw-bold mb-2">TWINT</div>
                        <img src="<?php echo esc_url( GERANCE_DONATE_TWINT_QR_URL ); ?>"
                             alt="QR TWINT"
                             style="max-width:180px; width:100%; height:auto;">
                        <div class="small text-muted mt-2">Scannez le QR avec votre app TWINT</div>
                    </div>
                <?php endif; ?>

                <?php if ( $has_paypal ) : ?>
                    <a href="<?php echo esc_url( GERANCE_DONATE_PAYPAL_URL ); ?>" target="_blank" rel="noopener"
                       class="btn btn-primary w-100 mb-2">
                        <i class="bi bi-paypal"></i> Faire un don via PayPal
                    </a>
                <?php endif; ?>

                <?php if ( $has_page ) : ?>
                    <a href="<?php echo esc_url( GERANCE_DONATE_PAGE_URL ); ?>" target="_blank" rel="noopener"
                       class="btn btn-outline-secondary w-100">
                        <i class="bi bi-globe"></i> Tous les moyens
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-header"><strong>Auteur</strong></div>
            <div class="card-body">
                <p class="mb-1"><strong>Guillaume Leroyer</strong></p>
                <p class="small text-muted mb-2">
                    Entrepreneur basé en Suisse, propriétaire qui gère lui-même son immeuble
                    et qui a développé ce plugin pour ses propres besoins, avant de le libérer
                    pour la communauté.
                </p>
                <p class="small mb-0">
                    <a href="https://leroyer.net" target="_blank" rel="noopener">leroyer.net</a><br>
                    <a href="<?php echo esc_url( GERANCE_BRAND_URL ); ?>" target="_blank" rel="noopener">
                        <?php echo esc_html( str_replace( array( 'https://', 'http://' ), '', GERANCE_BRAND_URL ) ); ?>
                    </a>
                </p>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><strong>Liens utiles</strong></div>
            <div class="card-body small">
                <ul class="list-unstyled mb-0">
                    <li class="mb-1">
                        <i class="bi bi-globe"></i>
                        <a href="<?php echo esc_url( GERANCE_BRAND_URL ); ?>" target="_blank" rel="noopener">
                            Site officiel
                        </a>
                    </li>
                    <li class="mb-1">
                        <i class="bi bi-github"></i>
                        <a href="https://github.com/guillaume1965/centgerance" target="_blank" rel="noopener">
                            Code source GitHub
                        </a>
                    </li>
                    <li class="mb-1">
                        <i class="bi bi-bug"></i>
                        <a href="https://github.com/guillaume1965/centgerance/issues" target="_blank" rel="noopener">
                            Signaler un bug
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

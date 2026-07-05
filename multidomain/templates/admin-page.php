<?php
/**
 * Admin page markup for Photolab Multidomain.
 *
 * Plain WP admin styling (widefat/form-table) — no Tailwind dependency,
 * since the master running this extension may not have the Photolab base
 * plugin (and its CSS build) installed.
 *
 * @package PhotolabMultidomain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Photolab Multidomain', 'photolab-multidomain' ); ?></h1>

	<!-- ── Satellites table ────────────────────────────────────────────── -->

	<h2><?php esc_html_e( 'Satelliti configurati', 'photolab-multidomain' ); ?></h2>
	<table class="widefat fixed striped" id="pmdSatellitesTable">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Label', 'photolab-multidomain' ); ?></th>
				<th><?php esc_html_e( 'URL', 'photolab-multidomain' ); ?></th>
				<th><?php esc_html_e( 'Username', 'photolab-multidomain' ); ?></th>
				<th><?php esc_html_e( 'Connessione', 'photolab-multidomain' ); ?></th>
				<th><?php esc_html_e( 'Azioni', 'photolab-multidomain' ); ?></th>
			</tr>
		</thead>
		<tbody id="pmdSatellitesTbody">
			<tr><td colspan="5"><?php esc_html_e( 'Caricamento...', 'photolab-multidomain' ); ?></td></tr>
		</tbody>
	</table>

	<!-- ── Add satellite form ──────────────────────────────────────────── -->

	<h2 style="margin-top:30px;"><?php esc_html_e( 'Aggiungi satellite', 'photolab-multidomain' ); ?></h2>
	<form id="pmdAddSatelliteForm">
		<table class="form-table">
			<tr>
				<th><label for="pmdLabel"><?php esc_html_e( 'Label', 'photolab-multidomain' ); ?></label></th>
				<td><input type="text" id="pmdLabel" class="regular-text" placeholder="<?php esc_attr_e( 'Sito Cliente A', 'photolab-multidomain' ); ?>" required></td>
			</tr>
			<tr>
				<th><label for="pmdUrl"><?php esc_html_e( 'URL sito', 'photolab-multidomain' ); ?></label></th>
				<td><input type="url" id="pmdUrl" class="regular-text" placeholder="https://cliente-a.com" required></td>
			</tr>
			<tr>
				<th><label for="pmdUsername"><?php esc_html_e( 'Username WP', 'photolab-multidomain' ); ?></label></th>
				<td><input type="text" id="pmdUsername" class="regular-text" required></td>
			</tr>
			<tr>
				<th><label for="pmdAppPassword"><?php esc_html_e( 'Application Password', 'photolab-multidomain' ); ?></label></th>
				<td>
					<input type="text" id="pmdAppPassword" class="regular-text" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx" required>
					<p class="description">
						<?php esc_html_e( 'Genera su Utenti → Profilo → Application Passwords, sul sito satellite.', 'photolab-multidomain' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Aggiungi satellite', 'photolab-multidomain' ); ?></button>
		</p>
	</form>

	<!-- ── Command panel ──────────────────────────────────────────────── -->

	<h2 style="margin-top:40px;"><?php esc_html_e( 'Pannello comandi', 'photolab-multidomain' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Prima configura almeno un satellite qui sopra, poi selezionalo per agire sui suoi album.', 'photolab-multidomain' ); ?></p>

	<table class="form-table">
		<tr>
			<th><label for="pmdTargetSatellite"><?php esc_html_e( 'Satellite target', 'photolab-multidomain' ); ?></label></th>
			<td>
				<select id="pmdTargetSatellite">
					<option value=""><?php esc_html_e( '— Seleziona —', 'photolab-multidomain' ); ?></option>
				</select>
				<button type="button" id="pmdRefreshAlbums" class="button" disabled><?php esc_html_e( 'Carica album', 'photolab-multidomain' ); ?></button>
				<span id="pmdRefreshStatus" style="display:none;margin-left:8px;"><?php esc_html_e( 'Caricamento...', 'photolab-multidomain' ); ?></span>
			</td>
		</tr>
	</table>

	<!-- Album list + actions (hidden until loaded) -->
	<div id="pmdCommandPanel" style="display:none;">
		<h3><?php esc_html_e( 'Album sul satellite', 'photolab-multidomain' ); ?></h3>
		<table class="widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Nome album', 'photolab-multidomain' ); ?></th>
					<th><?php esc_html_e( 'Foto', 'photolab-multidomain' ); ?></th>
					<th><?php esc_html_e( 'Stato', 'photolab-multidomain' ); ?></th>
					<th><?php esc_html_e( 'Scadenza', 'photolab-multidomain' ); ?></th>
					<th><?php esc_html_e( 'Azioni', 'photolab-multidomain' ); ?></th>
				</tr>
			</thead>
			<tbody id="pmdAlbumsTbody"></tbody>
		</table>

		<!-- Upload form -->
		<h3 style="margin-top:30px;"><?php esc_html_e( 'Carica nuovo album', 'photolab-multidomain' ); ?></h3>
		<form id="pmdUploadForm">
			<table class="form-table">
				<tr>
					<th><label for="pmdAlbumName"><?php esc_html_e( 'Nome album', 'photolab-multidomain' ); ?></label></th>
					<td><input type="text" id="pmdAlbumName" class="regular-text" required></td>
				</tr>
				<tr>
					<th><label for="pmdPrice"><?php esc_html_e( 'Prezzo per foto', 'photolab-multidomain' ); ?></label></th>
					<td><input type="number" id="pmdPrice" class="small-text" step="0.01" min="0" value="5" required></td>
				</tr>
				<tr>
					<th><label for="pmdExpiration"><?php esc_html_e( 'Data scadenza', 'photolab-multidomain' ); ?></label></th>
					<td><input type="date" id="pmdExpiration"></td>
				</tr>
				<tr>
					<th><label for="pmdFiles"><?php esc_html_e( 'Foto', 'photolab-multidomain' ); ?></label></th>
					<td><input type="file" id="pmdFiles" multiple accept="image/jpeg,image/png,image/webp,image/gif"></td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Carica sul satellite', 'photolab-multidomain' ); ?></button>
				<span id="pmdUploadStatus" style="display:none;margin-left:8px;"></span>
			</p>
		</form>
	</div>

	<div id="pmdAlert" hidden style="margin-top:15px;"></div>
</div>

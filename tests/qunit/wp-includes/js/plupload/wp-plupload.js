/* global wp, jQuery */

QUnit.module( 'wp.Uploader', {
	beforeEach: function() {
		this.$browser = jQuery( '<button type="button" id="wp-uploader-test-browser">Select Files</button>' ).appendTo( '#qunit-fixture' );
	}
} );

/*
 * Plupload initializes by way of timers, and this suite wraps every test
 * with sinon's fake timers, so the clock has to be advanced until PostInit
 * fires. The uploader is destroyed only after its initialization finished.
 */
function createUploader( test, options ) {
	var postInit = false,
		uploader = new wp.Uploader( jQuery.extend( {
			container: jQuery( '#qunit-fixture' ),
			browser: test.$browser
		}, options ) );

	uploader.uploader.bind( 'PostInit', function() {
		postInit = true;
	} );

	test.clock.tick( 1000 );

	return {
		uploader: uploader,
		postInit: postInit
	};
}

QUnit.test( 'Methods passed in options keep the instance as context', function( assert ) {
	var created = createUploader( this, {
			success: function() {
				return this;
			}
		} ),
		uploader = created.uploader,
		success = uploader.success;

	assert.ok( created.postInit, 'The uploader should finish initializing.' );
	assert.strictEqual( success(), uploader, 'A detached option callback should be called with the uploader as this.' );

	uploader.uploader.destroy();
} );

QUnit.test( 'Prototype methods keep the instance as context', function( assert ) {
	var created = createUploader( this ),
		uploader = created.uploader,
		param = uploader.param;

	assert.ok( created.postInit, 'The uploader should finish initializing.' );

	param( 'test_key', 'test_value' );

	assert.strictEqual( uploader.param( 'test_key' ), 'test_value', 'A detached prototype method should act on the uploader instance.' );

	uploader.uploader.destroy();
} );

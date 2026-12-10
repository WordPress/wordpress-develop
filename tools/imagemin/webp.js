const supportedChunks = new Set( [ 'VP8 ', 'VP8L', 'VP8X', 'ALPH' ] );
const unsupportedFlags = 0xef;

/**
 * Checks whether a WebP image can be safely re-encoded as a still image.
 *
 * @param {Buffer} contents The WebP image contents.
 *
 * @return {boolean} Whether the image has no metadata or animation to preserve.
 */
module.exports = ( contents ) => {
	if ( contents.length < 12 || 'RIFF' !== contents.toString( 'ascii', 0, 4 ) || 'WEBP' !== contents.toString( 'ascii', 8, 12 ) ) {
		return false;
	}

	if ( contents.readUInt32LE( 4 ) !== contents.length - 8 ) {
		return false;
	}

	let offset = 12;
	let hasImage = false;

	while ( offset < contents.length ) {
		if ( offset + 8 > contents.length ) {
			return false;
		}

		const type = contents.toString( 'ascii', offset, offset + 4 );
		const size = contents.readUInt32LE( offset + 4 );
		const dataStart = offset + 8;
		const dataEnd = dataStart + size;

		if ( dataEnd > contents.length || ! supportedChunks.has( type ) ) {
			return false;
		}

		if ( 'VP8X' === type && ( 10 !== size || contents[ dataStart ] & unsupportedFlags || 0 !== contents.readUIntLE( dataStart + 1, 3 ) ) ) {
			return false;
		}

		if ( 'VP8 ' === type || 'VP8L' === type ) {
			hasImage = true;
		}

		offset = dataEnd + ( size % 2 );
	}

	return offset === contents.length && hasImage;
};
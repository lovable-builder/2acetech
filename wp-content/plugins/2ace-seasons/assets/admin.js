/* 2ACE Seasons admin: colour pickers and the media picker for the mascot. */
jQuery(function ($) {
	$('.aceseas-color').wpColorPicker();

	$(document).on('click', '.aceseas-pick', function (e) {
		e.preventDefault();
		var box = $(this).closest('.aceseas-mascot');
		var frame = wp.media({ title: 'Choose the mascot picture', library: { type: 'image' }, multiple: false, button: { text: 'Use this picture' } });
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			box.find('.aceseas-mascot-id').val(a.id);
			var url = (a.sizes && a.sizes.medium) ? a.sizes.medium.url : a.url;
			box.find('.aceseas-mascot-preview').html($('<img>').attr('src', url).attr('alt', ''));
		});
		frame.open();
	});

	$(document).on('click', '.aceseas-clear', function (e) {
		e.preventDefault();
		var box = $(this).closest('.aceseas-mascot');
		box.find('.aceseas-mascot-id').val('');
		box.find('.aceseas-mascot-preview').empty();
	});
});

// The little JavaScript the site has. Everything works without it; this only adds comfort.

// Buttons and links with data-confirm="Question?" ask before they act (deleting in the admin panel).
document.addEventListener('click', function (e) {
  var el = e.target.closest('[data-confirm]');
  if (el && !window.confirm(el.getAttribute('data-confirm'))) {
    e.preventDefault();
  }
});

// The cart: changing a quantity sends the form, so «Update cart» is not needed.
document.querySelectorAll('.cart .qty').forEach(function (input) {
  input.addEventListener('change', function () { input.form.submit(); });
});

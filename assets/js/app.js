$(function () {
  $('[data-confirm]').on('submit', function (event) {
    if (!window.confirm($(this).attr('data-confirm'))) {
      event.preventDefault();
    }
  });

  $('[data-progress-output]').on('input change', function () {
    var output = document.getElementById($(this).data('progress-output'));
    if (output) {
      output.textContent = $(this).val() + '%';
    }
  });

  $('[data-print]').on('click', function () {
    window.print();
  });

  $('[data-sidebar-toggle]').on('click', function () {
    $('#appSidebar').addClass('is-open');
    $('.sidebar-scrim').addClass('is-visible');
  });
  $('[data-sidebar-close]').on('click', function () {
    $('#appSidebar').removeClass('is-open');
    $('.sidebar-scrim').removeClass('is-visible');
  });
});

(function () {
  var alertTypes = [
    { className: 'alert-danger', type: 'error', title: 'Error' },
    { className: 'alert-success', type: 'success', title: 'Success' },
    { className: 'alert-warning', type: 'warning', title: 'Warning' },
    { className: 'alert-info', type: 'info', title: 'Information' }
  ];
  var signatures = new WeakMap();
  var queue = [];
  var dialog;
  var dialogTitle;
  var dialogMessage;
  var closeButton;

  function getDialog() {
    if (dialog) return dialog;

    dialog = document.createElement('dialog');
    dialog.className = 'app-alert-dialog';
    dialog.setAttribute('aria-labelledby', 'appAlertTitle');
    dialog.setAttribute('aria-describedby', 'appAlertMessage');

    var content = document.createElement('div');
    content.className = 'app-alert-dialog-content';

    dialogTitle = document.createElement('h2');
    dialogTitle.className = 'app-alert-dialog-title';
    dialogTitle.id = 'appAlertTitle';

    dialogMessage = document.createElement('p');
    dialogMessage.className = 'app-alert-dialog-message';
    dialogMessage.id = 'appAlertMessage';

    closeButton = document.createElement('button');
    closeButton.className = 'btn btn-primary app-alert-dialog-button';
    closeButton.type = 'button';
    closeButton.textContent = 'Close';
    closeButton.addEventListener('click', function () { dialog.close(); });

    content.appendChild(dialogTitle);
    content.appendChild(dialogMessage);
    content.appendChild(closeButton);
    dialog.appendChild(content);
    dialog.addEventListener('close', function () {
      window.setTimeout(showNext, 0);
    });
    document.body.appendChild(dialog);
    return dialog;
  }

  function showNext() {
    if (!queue.length) return;

    var item = queue.shift();
    var popup = getDialog();
    popup.className = 'app-alert-dialog app-alert-dialog-' + item.type;
    dialogTitle.textContent = item.title;
    dialogMessage.textContent = item.message;

    if (typeof popup.showModal === 'function') {
      popup.showModal();
      closeButton.focus();
    } else {
      window.alert(item.title + ': ' + item.message);
      showNext();
    }
  }

  function scanAlerts() {
    document.querySelectorAll('.alert').forEach(function (element) {
      var alertType = alertTypes.find(function (type) {
        return element.classList.contains(type.className);
      });
      var message = element.textContent.trim();

      if (!alertType || element.getAttribute('role') === 'note' || element.classList.contains('d-none') || !message) {
        signatures.delete(element);
        return;
      }

      var signature = alertType.type + '\n' + message;
      if (signatures.get(element) === signature) return;

      signatures.set(element, signature);
      element.classList.add('popup-source-hidden');
      queue.push({ type: alertType.type, title: alertType.title, message: message });
    });

    showNext();
  }

  scanAlerts();
  new MutationObserver(scanAlerts).observe(document.body, {
    attributes: true,
    attributeFilter: ['class'],
    childList: true,
    subtree: true
  });
}());
(function () {
  var button = document.getElementById('bellBtn');
  var panel = document.getElementById('deadlineNotificationsPanel');
  var count = document.getElementById('deadlineNotificationCount');
  var status = document.getElementById('deadlineNotificationStatus');
  var list = document.getElementById('deadlineNotificationList');
  if (!button || !panel || !count || !status || !list) return;

  function formatDeadline(value) {
    var date = new Date(String(value).replace(' ', 'T'));
    return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString();
  }

  function renderNotifications(notifications) {
    list.textContent = '';
    count.hidden = notifications.length === 0;
    count.textContent = notifications.length > 99 ? '99+' : String(notifications.length);
    button.setAttribute('aria-label', notifications.length
      ? 'Assignment deadline notifications, ' + notifications.length + ' upcoming'
      : 'Assignment deadline notifications, none upcoming');

    if (!notifications.length) {
      status.textContent = 'No unsubmitted assignments are due in the next 7 days.';
      return;
    }

    status.textContent = notifications.length + ' upcoming assignment' + (notifications.length === 1 ? '' : 's');
    notifications.forEach(function (notification) {
      var item = document.createElement('li');
      var link = document.createElement('a');
      var title = document.createElement('strong');
      var details = document.createElement('span');
      var deadline = document.createElement('time');
      var courseUrl = new URL(button.getAttribute('data-course-path'), window.location.href);

      courseUrl.searchParams.set('course_id', notification.course_id);
      courseUrl.searchParams.set('module_id', notification.module_id);
      link.href = courseUrl.href;
      link.className = 'notification-link';
      title.textContent = notification.title;
      details.textContent = notification.course_name + ' · ' + notification.module_code;
      deadline.dateTime = String(notification.deadline).replace(' ', 'T');
      deadline.textContent = 'Due ' + formatDeadline(notification.deadline);
      link.appendChild(title);
      link.appendChild(details);
      link.appendChild(deadline);
      item.appendChild(link);
      list.appendChild(item);
    });
  }

  fetch(button.getAttribute('data-endpoint'), {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
    cache: 'no-store'
  })
    .then(function (response) {
      if (!response.ok) throw new Error('The deadline service returned an error.');
      return response.json();
    })
    .then(function (payload) {
      if (!payload.ok || !Array.isArray(payload.notifications)) {
        throw new Error(payload.error || 'Assignment deadlines could not be loaded.');
      }
      renderNotifications(payload.notifications);
    })
    .catch(function () {
      count.hidden = true;
      button.setAttribute('aria-label', 'Assignment deadline notifications unavailable');
      status.textContent = 'Assignment deadlines could not be loaded. Try again later.';
    });

  button.addEventListener('click', function () {
    var open = button.getAttribute('aria-expanded') !== 'true';
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    panel.hidden = !open;
  });

  document.addEventListener('click', function (event) {
    if (!event.target.closest('.deadline-notifications')) {
      button.setAttribute('aria-expanded', 'false');
      panel.hidden = true;
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !panel.hidden) {
      button.setAttribute('aria-expanded', 'false');
      panel.hidden = true;
      button.focus();
    }
  });
}());
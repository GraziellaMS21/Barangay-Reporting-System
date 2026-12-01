  const applyReviewValue = (control, value, eventType = 'change') => {
    control.value = value ?? '';
    control.dispatchEvent(new Event(eventType, { bubbles: true }));
  };

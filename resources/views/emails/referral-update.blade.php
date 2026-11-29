<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, sans-serif; max-width: 34rem; margin: 0 auto; padding: 1.5rem;">
  <p style="margin: 0; color: #1e3a8a; font-weight: 700;">Barangay Calarian &mdash; Report update</p>
  <h1 style="font-size: 1.15rem; margin: .5rem 0 1rem;">{{ $subjectLine }}</h1>
  <p style="margin: 0 0 1rem;">{{ $bodyLine }}</p>
  @if($trackingUrl)
  <p style="margin: 0;">
    <a href="{{ $trackingUrl }}">Track your report {{ $trackingCode }}</a>
  </p>
  @else
  <p>Contact Barangay Calarian to receive a replacement private access link.</p>
  @endif
  <p style="margin: 1.5rem 0 0; color: #6b7280; font-size: .85rem;">
    For life-threatening emergencies call 911. This online system is not monitored in real time.
  </p>
</body>
</html>

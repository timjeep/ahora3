<!DOCTYPE html>
<html>
<body>
    <p>You have been invited to join {{ $invitation->invitable->name }} on {{ config('app.name') }}.</p>
    <p><a href="{{ $invitationUrl }}">Accept invitation</a></p>
</body>
</html>

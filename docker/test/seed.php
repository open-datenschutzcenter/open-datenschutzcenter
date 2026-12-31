<?php
// Creates test data in an empty database. Used by docker/test/start.sh only.

use App\Entity\{AuditTomAbteilung, AuditTomStatus, AuditTomZiele, DatenweitergabeGrundlagen, DatenweitergabeStand, Produkte, Team, User, VVTGrundlage, VVTPersonen, VVTRisiken, VVTStatus};
use App\Kernel;

require dirname(__DIR__, 2) . '/config/bootstrap.php';

$kernel = new Kernel('prod', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();

if ($em->getRepository(Team::class)->count([]) > 0) {
    echo "Testdaten sind schon vorhanden.\n";
    exit(0);
}

function make(string $class, array $values): object
{
    $object = new $class();
    foreach ($values as $name => $value) {
        $object->{'set' . $name}($value);
    }
    return $object;
}

$team = make(Team::class, [
    'Name' => 'Musterverein', 'Strasse' => 'Teststr. 1', 'Plz' => '12345', 'Stadt' => 'Teststadt',
    'Email' => 'verein@test.local', 'Telefon' => '030 123', 'Ceo' => 'Kim Muster', 'Dsb' => 'Alex Schutz',
    'Activ' => true, 'Slug' => 'musterverein',
]);
$user = make(User::class, [
    'Email' => 'chef@test.local', 'Username' => 'chef@test.local', 'FirstName' => 'Chef', 'LastName' => 'Test',
    'CreatedAt' => new DateTime(), 'Roles' => [],
]);
$em->persist($team);
$em->persist($user);
$user->addTeam($team);
$team->addAdmin($user);

foreach ([
    VVTPersonen::class => ['Beschäftigte', 'Mitglieder'],
    VVTRisiken::class => ['Datenverlust', 'Unbefugter Zugriff'],
    VVTGrundlage::class => ['Art. 6 Abs. 1 lit. b DSGVO', 'Einwilligung'],
    VVTStatus::class => ['In Bearbeitung', 'Fertig'],
    Produkte::class => ['Vereinsverwaltung'],
    DatenweitergabeGrundlagen::class => ['Vertrag nach Art. 28 DSGVO'],
    DatenweitergabeStand::class => ['Vertrag geprüft'],
    AuditTomZiele::class => ['Vertraulichkeit', 'Verfügbarkeit'],
    AuditTomAbteilung::class => ['Verwaltung'],
] as $class => $names) {
    foreach ($names as $name) {
        $em->persist(make($class, ['Name' => $name, 'Team' => $team, 'Activ' => true]));
    }
}
foreach (['Offen' => '#dc2626', 'Erledigt' => '#16a34a'] as $name => $color) {
    $em->persist(make(AuditTomStatus::class, ['Name' => $name, 'Color' => $color]));
}
$em->flush();
echo "Testdaten angelegt.\n";

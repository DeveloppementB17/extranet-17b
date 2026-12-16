<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Alert\AlertType;
use App\Alert\TimeCreditUsageAlertService;
use App\Entity\Entreprise;
use App\Entity\EntrepriseAlertConfig;
use App\Entity\EntrepriseAlertDispatch;
use App\Entity\TimeCredit;
use App\Entity\TimeCreditMovement;
use App\Entity\User;
use App\Repository\EntrepriseAlertConfigRepository;
use App\Repository\EntrepriseAlertDispatchRepository;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;

final class EntrepriseAlertTest extends DocumentWebTestCase
{
    use MailerAssertionsTrait;

    public function testAdminSeesAlertSectionAndCanSaveConfig(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get('doctrine')->getManager();

        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin-test@17b.test']);
        $nord = $em->getRepository(Entreprise::class)->findOneBy(['slug' => 'demo-nord']);
        self::assertNotNull($admin);
        self::assertNotNull($nord);
        $nordId = $nord->getId();
        self::assertNotNull($nordId);

        $browser->loginUser($admin);
        $crawler = $browser->request('GET', '/admin/entreprises/'.$nordId.'/modifier');
        self::assertResponseIsSuccessful();

        $html = (string) $browser->getResponse()->getContent();
        self::assertStringContainsString('Alertes', $html);
        self::assertStringContainsString('Utilisation des crédits temps', $html);

        $form = $crawler->selectButton('Enregistrer')->form();
        $form['admin_entreprise[timeCreditUsageAlert][enabled]']->tick();
        $form['admin_entreprise[timeCreditUsageAlert][thresholdPercent]'] = '75';
        $form['admin_entreprise[timeCreditUsageAlert][recipientEmailsAsText]'] = "alerte@example.test\nguillaume.bex@b17.fr";
        $browser->submit($form);
        self::assertResponseRedirects('/admin/entreprises');

        $em->clear();
        $config = $em->getRepository(EntrepriseAlertConfig::class)->findOneBy([
            'entreprise' => $nordId,
            'type' => AlertType::TIME_CREDIT_USAGE,
        ]);
        self::assertInstanceOf(EntrepriseAlertConfig::class, $config);
        self::assertTrue($config->isEnabled());
        self::assertSame(75, $config->getThresholdPercent());
        self::assertSame(['alerte@example.test', 'guillaume.bex@b17.fr'], $config->getRecipientEmails());
    }

    public function testAgencyEntrepriseHasNoAlertSection(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get('doctrine')->getManager();

        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin-test@17b.test']);
        $agency = $em->getRepository(Entreprise::class)->findOneBy(['slug' => '17b']);
        self::assertNotNull($admin);
        self::assertNotNull($agency);

        $browser->loginUser($admin);
        $browser->request('GET', '/admin/entreprises/'.$agency->getId().'/modifier');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Utilisation des crédits temps', (string) $browser->getResponse()->getContent());
    }

    public function testThresholdCrossingSendsEmailOnceAndShowsBanner(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get('doctrine')->getManager();

        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin-test@17b.test']);
        $customer = $em->getRepository(User::class)->findOneBy(['email' => 'user-nord@clients.test']);
        $nord = $em->getRepository(Entreprise::class)->findOneBy(['slug' => 'demo-nord']);
        self::assertNotNull($admin);
        self::assertNotNull($customer);
        self::assertNotNull($nord);

        $configRepo = static::getContainer()->get(EntrepriseAlertConfigRepository::class);
        $config = $configRepo->getOrCreate($nord, AlertType::TIME_CREDIT_USAGE);
        $config
            ->setEnabled(true)
            ->setThresholdPercent(75)
            ->setRecipientEmails(['alerte-seuil@example.test']);
        $em->persist($config);

        $credit = (new TimeCredit())
            ->setEntreprise($nord)
            ->setTitle('Crédit alerte test')
            ->setTotalMinutes(100)
            ->setRemainingMinutes(100)
            ->setCreatedBy($admin)
            ->setArchived(false);
        $allocation = (new TimeCreditMovement())
            ->setTimeCredit($credit)
            ->setCreatedBy($admin)
            ->setType(TimeCreditMovement::TYPE_ALLOCATION)
            ->setDeltaMinutes(100)
            ->setDescription('Allocation test')
            ->setOccurredAt(new \DateTimeImmutable());
        $credit->addMovement($allocation);
        $em->persist($credit);
        $em->flush();

        $alertService = static::getContainer()->get(TimeCreditUsageAlertService::class);

        // 70 % : pas encore le seuil.
        $credit->setRemainingMinutes(30);
        $em->flush();
        $alertService->evaluateAfterBalanceChange($credit);
        self::assertEmailCount(0);

        // 75 % : déclenchement.
        $credit->setRemainingMinutes(25);
        $em->flush();
        $alertService->evaluateAfterBalanceChange($credit);
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage(), 'to', 'alerte-seuil@example.test');
        self::assertEmailSubjectContains(self::getMailerMessage(), 'Alerte crédit temps');

        $dispatchRepo = static::getContainer()->get(EntrepriseAlertDispatchRepository::class);
        $active = $dispatchRepo->findActive($config, 'time_credit:'.$credit->getId(), 'threshold:75');
        self::assertInstanceOf(EntrepriseAlertDispatch::class, $active);

        // Second passage : pas de nouvel email.
        $alertService->evaluateAfterBalanceChange($credit);
        self::assertEmailCount(1);

        // Bandeau visible pour le client.
        $browser->loginUser($customer);
        $browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        $html = (string) $browser->getResponse()->getContent();
        self::assertStringContainsString('Alerte crédit temps', $html);
        self::assertStringContainsString('Crédit alerte test', $html);

        // Remontée sous le seuil → résolution, puis nouveau franchissement → 2e email.
        $credit->setRemainingMinutes(50);
        $em->flush();
        $alertService->evaluateAfterBalanceChange($credit);
        self::assertFalse($dispatchRepo->findActive($config, 'time_credit:'.$credit->getId(), 'threshold:75') instanceof EntrepriseAlertDispatch);

        $credit->setRemainingMinutes(20);
        $em->flush();
        $alertService->evaluateAfterBalanceChange($credit);
        self::assertEmailCount(2);

        // Crédit archivé au-dessus du seuil : email OK, mais pas de bandeau.
        $credit->setRemainingMinutes(0);
        $credit->setArchived(true);
        $em->flush();
        $alertService->evaluateAfterBalanceChange($credit);

        $browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Crédit alerte test', (string) $browser->getResponse()->getContent());
    }

    public function testEnabledAlertRequiresAtLeastOneEmail(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get('doctrine')->getManager();

        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin-test@17b.test']);
        $sud = $em->getRepository(Entreprise::class)->findOneBy(['slug' => 'demo-sud']);
        self::assertNotNull($admin);
        self::assertNotNull($sud);

        $browser->loginUser($admin);
        $crawler = $browser->request('GET', '/admin/entreprises/'.$sud->getId().'/modifier');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Enregistrer')->form();
        $form['admin_entreprise[timeCreditUsageAlert][enabled]']->tick();
        $form['admin_entreprise[timeCreditUsageAlert][thresholdPercent]'] = '80';
        $form['admin_entreprise[timeCreditUsageAlert][recipientEmailsAsText]'] = '';
        $browser->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('au moins un email', (string) $browser->getResponse()->getContent());
    }
}

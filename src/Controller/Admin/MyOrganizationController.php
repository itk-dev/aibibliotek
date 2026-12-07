<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Form\OrganizationType;
use App\Security\CurrentUser;
use App\Security\EmailDomain;
use App\Security\Roles;
use App\Security\UserOrganization;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(Roles::DOMAIN_MANAGER)]
final class MyOrganizationController extends AbstractController
{
    #[Route(path: '/admin/my-organization', name: 'app_admin_my_organization', methods: ['GET', 'POST'])]
    public function edit(Request $request, CurrentUser $currentUser, UserOrganization $userOrganization, EntityManagerInterface $entityManager): Response
    {
        $user = $currentUser->get();
        $organization = $userOrganization->of($user);
        if (null === $organization) {
            return $this->render('admin/organization/my_organization.html.twig', ['organization' => null]);
        }

        $form = $this->createForm(OrganizationType::class, $organization, [
            'self_service' => true,
            'required_domain' => EmailDomain::of($user),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'admin.organization.flash.updated');

            return $this->redirectToRoute('app_admin_my_organization');
        }

        return $this->render('admin/organization/my_organization.html.twig', [
            'organization' => $organization,
            'form' => $form,
        ], new Response('', $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}

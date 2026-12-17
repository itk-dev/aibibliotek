<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\AssistantExporter;
use App\Assistant\Format\FormatAdapterRegistry;
use App\Assistant\MissingBaseModelException;
use App\Entity\Assistant;
use App\Entity\AssistantVersion;
use App\Security\CurrentUser;
use App\Security\UserOrganization;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\String\Slugger\SluggerInterface;

final class AssistantController extends AbstractController
{
    /**
     * Whitelisted tab ids for the detail page. The `?tab=` query
     * parameter is validated against this list; anything else falls
     * back to {@see self::DEFAULT_TAB} silently.
     */
    private const array DETAIL_TABS = ['beskrivelse', 'viden', 'systemprompt', 'json', 'versioner'];
    private const string DEFAULT_TAB = 'beskrivelse';

    /**
     * The only format offered as a download on the detail page.
     *
     * Curators are not expected to weigh five interchange formats against
     * each other, so the tab offers the one the catalogue is built around.
     * The export route still accepts any registered `?format=`.
     */
    private const string DOWNLOAD_FORMAT = 'openwebui';

    #[Route(path: '/assistant/{id}', name: 'app_assistant_show', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
    public function show(Assistant $assistant, Request $request, AssistantExporter $exporter, FormatAdapterRegistry $formats): Response
    {
        $tab = (string) $request->query->get('tab', self::DEFAULT_TAB);
        if (!\in_array($tab, self::DETAIL_TABS, true)) {
            $tab = self::DEFAULT_TAB;
        }

        return $this->render('assistant/show.html.twig', [
            'assistant' => $assistant,
            'tab' => $tab,
            'tabs' => self::DETAIL_TABS,
            'exportFormats' => [self::DOWNLOAD_FORMAT => $formats->label(self::DOWNLOAD_FORMAT)],
            'exportWarnings' => $exporter->warningsByFormat($assistant)[self::DOWNLOAD_FORMAT] ?? [],
            'systemPrompt' => 'systemprompt' === $tab ? $exporter->systemPrompt($assistant) : null,
        ]);
    }

    #[Route(path: '/assistant/{id}/version/{number}', name: 'app_assistant_version', requirements: ['id' => Requirement::ULID, 'number' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function version(Assistant $assistant, int $number, AssistantExporter $exporter, FormatAdapterRegistry $formats): Response
    {
        $version = $assistant->getVersion($number) ?? throw $this->createNotFoundException();

        return $this->render('assistant/version.html.twig', [
            'assistant' => $assistant,
            'version' => $version,
            'latestVersion' => $assistant->getLatestVersion(),
            'exportFormats' => [self::DOWNLOAD_FORMAT => $formats->label(self::DOWNLOAD_FORMAT)],
            'systemPrompt' => $exporter->systemPrompt($assistant, $version),
        ]);
    }

    #[Route(path: '/assistant/{id}/system-prompt', name: 'app_assistant_system_prompt', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
    public function systemPrompt(Assistant $assistant, Request $request, AssistantExporter $exporter, SluggerInterface $slugger): Response
    {
        $prompt = $exporter->systemPrompt($assistant, $this->requestedVersion($assistant, $request));
        if (null === $prompt) {
            throw $this->createNotFoundException();
        }

        $slug = $slugger->slug($assistant->getTitle())->lower()->toString();
        $filename = ('' === $slug ? 'assistant' : $slug).'-systemprompt.txt';

        $response = new Response($prompt, Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
        $response->headers->set(
            'Content-Disposition',
            HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
        );

        return $response;
    }

    #[Route(path: '/assistant/{id}/export', name: 'app_assistant_export', requirements: ['id' => Requirement::ULID], methods: ['GET'])]
    public function export(Assistant $assistant, Request $request, AssistantExporter $exporter, SluggerInterface $slugger, CurrentUser $currentUser, UserOrganization $userOrganization): Response
    {
        $format = $request->query->getString('format') ?: null;

        try {
            $exported = $exporter->exportForOrganization(
                $assistant,
                $format,
                $userOrganization->of($currentUser->get()),
                $this->requestedVersion($assistant, $request),
            );
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException();
        } catch (MissingBaseModelException) {
            $this->addFlash('warning', 'assistant.detail.flash.missing_base_model');

            return $this->redirectToRoute('app_assistant_show', ['id' => $assistant->getId()]);
        }

        $slug = $slugger->slug($assistant->getTitle())->lower()->toString();
        $filename = ('' === $slug ? 'assistant' : $slug).'.'.$exported->extension;

        $response = new Response($exported->payload, Response::HTTP_OK, ['Content-Type' => $exported->mediaType]);
        $response->headers->set(
            'Content-Disposition',
            HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
        );
        if ([] !== $exported->warnings) {
            $response->headers->set('X-Export-Warning', implode(' ', $exported->warnings));
        }

        return $response;
    }

    private function requestedVersion(Assistant $assistant, Request $request): ?AssistantVersion
    {
        if (!$request->query->has('version')) {
            return null;
        }

        return $assistant->getVersion($request->query->getInt('version')) ?? throw $this->createNotFoundException();
    }
}

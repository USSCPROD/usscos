<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\ArtworkService;
use App\Services\JobDocumentService;
use App\Services\JobBinderService;
use App\Services\BinderOwner;

/**
 * The Digital Job Binder — everything about a job, hung off its sales order.
 *
 * Artwork: proofs and mockups with full revision history and an approval trail.
 * Documents: the paperwork on the job, the customer's purchase order above all.
 *
 * Both hang off the sales order rather than off its status, so the binder stays with the
 * job for good — invoicing does not close it, and an invoice links back to its order.
 *
 * A QUOTE HAS A BINDER TOO. A proof usually arrives before anybody has accepted
 * anything, so every action here takes a BinderOwner and serves both; the quote's files
 * move onto the order when it converts. The only differences are which column holds the
 * row, which folder the bytes go in, and where the form posts back to — and BinderOwner
 * knows all three, so there is one copy of each action rather than two that drift.
 */
class JobBinderController extends Controller
{
    private ArtworkService $artwork;
    private JobDocumentService $documents;
    private JobBinderService $binder;

    public function __construct()
    {
        parent::__construct();
        $this->artwork   = new ArtworkService();
        $this->documents = new JobDocumentService();
        $this->binder    = new JobBinderService();
    }

    /** One QA answer. */
    public function storeQa(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $this->binder->recordResult((int)$id, $_POST);
            Session::flash('success', 'Recorded.');
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $response->redirect('/sales-orders/' . (int)$id . '#qa');
    }

    /** File a document against the job — a customer PO, a BOL, a signed proof. */
    public function storeDocument(Request $request, Response $response, string $id = '0'): Response
    {
        return $this->fileDocument($response, BinderOwner::order((int)$id));
    }

    /** The same, on a quote. */
    public function storeQuoteDocument(Request $request, Response $response, string $id = '0'): Response
    {
        return $this->fileDocument($response, BinderOwner::quote((int)$id));
    }

    private function fileDocument(Response $response, BinderOwner $owner): Response
    {
        $result = $this->documents->addMany($owner, $_POST, $_FILES['document_file'] ?? null);

        if ($result['filed'] > 0) {
            Session::flash('success', $result['filed'] === 1
                ? 'Filed on the job binder.'
                : $result['filed'] . ' documents filed on the job binder.');
        }

        // Reported separately from the successes, because a part-filed batch is both:
        // saying only "3 filed" would hide the one that did not.
        if ($result['problems'] !== []) {
            Session::flash('error', implode('; ', $result['problems']));
        }

        return $response->redirect($owner->urlBase() . '#documents');
    }

    /** Take a document off the binder. The file and the record are kept. */
    public function removeDocument(Request $request, Response $response, string $id = '0', string $documentId = '0'): Response
    {
        $this->documents->remove((int)$documentId);
        Session::flash('success', 'Removed from the binder.');

        return $response->redirect('/sales-orders/' . (int)$id . '#documents');
    }

    public function removeQuoteDocument(Request $request, Response $response, string $id = '0', string $documentId = '0'): Response
    {
        $this->documents->remove((int)$documentId);
        Session::flash('success', 'Removed from the quote.');

        return $response->redirect('/quotes/' . (int)$id . '#documents');
    }

    /** Add a new artwork item, with its first revision. */
    public function storeArtwork(Request $request, Response $response, string $id = '0'): Response
    {
        return $this->createArtwork($response, BinderOwner::order((int)$id));
    }

    /** The same, on a quote — where a customer proof usually starts. */
    public function storeQuoteArtwork(Request $request, Response $response, string $id = '0'): Response
    {
        return $this->createArtwork($response, BinderOwner::quote((int)$id));
    }

    private function createArtwork(Response $response, BinderOwner $owner): Response
    {
        try {
            $this->artwork->create($owner, $_POST, $_FILES['artwork_file'] ?? null);
            Session::flash('success', 'Artwork added.');
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $response->redirect($owner->urlBase() . '#artwork');
    }

    /** Upload a new version of existing artwork. */
    public function storeRevision(Request $request, Response $response, string $id = '0', string $artworkId = '0'): Response
    {
        return $this->createRevision($response, BinderOwner::order((int)$id), (int)$artworkId);
    }

    public function storeQuoteRevision(Request $request, Response $response, string $id = '0', string $artworkId = '0'): Response
    {
        return $this->createRevision($response, BinderOwner::quote((int)$id), (int)$artworkId);
    }

    private function createRevision(Response $response, BinderOwner $owner, int $artworkId): Response
    {
        try {
            $this->artwork->addRevision($artworkId, $_POST, $_FILES['artwork_file'] ?? null);
            Session::flash('success', 'New revision uploaded.');
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $response->redirect($owner->urlBase() . '#artwork');
    }

    /** Record that a specific revision was approved or rejected. */
    public function decide(Request $request, Response $response, string $id = '0', string $revisionId = '0'): Response
    {
        return $this->recordDecision($request, $response, BinderOwner::order((int)$id), (int)$revisionId);
    }

    public function decideOnQuote(Request $request, Response $response, string $id = '0', string $revisionId = '0'): Response
    {
        return $this->recordDecision($request, $response, BinderOwner::quote((int)$id), (int)$revisionId);
    }

    private function recordDecision(Request $request, Response $response, BinderOwner $owner, int $revisionId): Response
    {
        $status = (string)$request->post('decision', '');

        try {
            $this->artwork->decide($revisionId, $status, [
                'source' => $request->post('source'),
                'name'   => $request->post('decided_name'),
                'note'   => $request->post('decision_note'),
            ]);
            Session::flash('success', $status === 'approved' ? 'Approval recorded.' : 'Rejection recorded.');
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $response->redirect($owner->urlBase() . '#artwork');
    }

    /** Hide an artwork item. Revisions and their approvals are kept. */
    public function removeArtwork(Request $request, Response $response, string $id = '0', string $artworkId = '0'): Response
    {
        $this->artwork->remove((int)$artworkId);
        Session::flash('success', 'Artwork removed from the binder. Its history is kept.');

        return $response->redirect('/sales-orders/' . (int)$id . '#artwork');
    }

    public function removeQuoteArtwork(Request $request, Response $response, string $id = '0', string $artworkId = '0'): Response
    {
        $this->artwork->remove((int)$artworkId);
        Session::flash('success', 'Artwork removed from the quote. Its history is kept.');

        return $response->redirect('/quotes/' . (int)$id . '#artwork');
    }
}

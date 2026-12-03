<?php

namespace App\Filters;

use App\Libraries\UploadLimits;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * When a form (usually with photos) is bigger than PHP's post_max_size, PHP
 * throws the whole form away, including the CSRF token, so the user got
 * "The action you requested is not allowed". Send them back with the real
 * reason instead. Runs before the CSRF filter.
 */
class PostTooLarge implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtolower($request->getMethod()) !== 'post' || $_POST !== [] || $_FILES !== []) {
            return null;
        }
        $length = (int) $request->getServer('CONTENT_LENGTH');
        $max    = UploadLimits::maxPostBytes();
        if ($max === 0 || $length <= $max) {
            return null;
        }

        $message = sprintf(
            'The files you chose add up to %s, but the server accepts at most %s in one go. Upload fewer or smaller files at a time.',
            UploadLimits::human($length),
            UploadLimits::human($max)
        );
        // Photo uploads sent by script (roof designer) expect JSON, not a redirect.
        if ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
            return service('response')->setStatusCode(413)->setJSON(['ok' => false, 'error' => $message]);
        }

        return redirect()->back()->with('error', $message);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}

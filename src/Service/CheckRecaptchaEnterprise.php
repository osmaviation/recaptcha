<?php

namespace OSMAviation\Recaptcha\Service;

/**
 * Validate a reCAPTCHA Enterprise token through the CreateAssessment API.
 *
 * @link https://cloud.google.com/recaptcha/docs/create-assessment-website
 */
class CheckRecaptchaEnterprise implements RecaptchaInterface
{
    /**
     * Create an assessment for the token and evaluate validity, action and score.
     *
     * @param string $challenge
     * @param string $response
     *
     * @return bool
     */
    public function check($challenge, $response)
    {
        $config = app('config');
        $expectedAction = $config->get('recaptcha.actions.register');

        $assessment = app('recaptcha.driver')
            ->setUrl($this->assessmentUrl())
            ->post([
                'event' => [
                    'token' => (string) $response,
                    'siteKey' => value($config->get('recaptcha.public_key')),
                    'expectedAction' => $expectedAction,
                    'userIpAddress' => app('request')->getClientIp(),
                    'userAgent' => app('request')->userAgent(),
                ],
            ]);

        if ($assessment === false) {
            return false;
        }

        if (! data_get($assessment, 'tokenProperties.valid', false)) {
            return false;
        }

        if (data_get($assessment, 'tokenProperties.action') !== $expectedAction) {
            return false;
        }

        $score = data_get($assessment, 'riskAnalysis.score');

        return $score !== null && floatval($config->get('recaptcha.threshold')) < floatval($score);
    }

    /**
     * Build the CreateAssessment endpoint for the configured project.
     *
     * @return string
     */
    protected function assessmentUrl()
    {
        $config = app('config');

        return sprintf(
            'https://recaptchaenterprise.googleapis.com/v1/projects/%s/assessments?key=%s',
            rawurlencode((string) $config->get('recaptcha.enterprise.project_id')),
            rawurlencode((string) $config->get('recaptcha.enterprise.api_key'))
        );
    }

    public function getTemplate()
    {
        return 'captchav3';
    }

    public function getResponseKey()
    {
        return 'g-recaptcha-response';
    }
}

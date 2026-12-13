<?php

declare(strict_types=1);

namespace OpenDxp\DataObject\BlockDataMarshaller;

use OpenDxp\Marshaller\MarshallerInterface;

/**
 * @internal
 */
class Password implements MarshallerInterface
{
    public function marshal(mixed $value, array $params = []): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        return $params['fieldDefinition']->toHash($value);
    }

    public function unmarshal(mixed $value, array $params = []): mixed
    {
        return $value;
    }
}

<?php

namespace PK\Events\MessageBrokers;

use PK\Events\Message;
use PK\Events\MessageBroker;

/**
 * Временная заглушка брокера сообщений.
 *
 * Доменные события продолжают формироваться и публиковаться бизнес-логикой,
 * но никуда не доставляются. Реализация интерфейса MessageBroker оставлена
 * как точка расширения для будущих брокеров (Kafka, RabbitMQ, NATS и т.п.).
 */
final class NullMessageBroker implements MessageBroker
{
    public function publish(Message $message): void
    {
        // Намеренно пусто: события не доставляются до подключения реального брокера.
    }
}

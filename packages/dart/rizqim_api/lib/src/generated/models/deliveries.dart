// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';
import 'pickup.dart';
import 'dropoff.dart';
import 'customer.dart';
import 'items.dart';
import 'payment.dart';
import 'confirmation_mode.dart';
import 'flags.dart';
import 'fail.dart';
import 'handover.dart';
import 'times.dart';

part 'deliveries.g.dart';

@JsonSerializable()
class Deliveries {
  const Deliveries({
    required this.uuid,
    required this.orderUuid,
    required this.orderCode,
    required this.state,
    required this.version,
    required this.sequence,
    required this.offerExpiresAt,
    required this.pickup,
    required this.dropoff,
    required this.customer,
    required this.items,
    required this.payment,
    required this.confirmation,
    required this.codeAttemptsLeft,
    required this.earning,
    required this.flags,
    required this.fail,
    required this.handover,
    required this.times,
    required this.foodLostAt,
    required this.foodLostCharged,
  });

  factory Deliveries.fromJson(Map<String, Object?> json) =>
      _$DeliveriesFromJson(json);

  final String uuid;
  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  @JsonKey(name: 'order_code')
  final String orderCode;
  final DeliveryState state;
  final int version;
  final int sequence;
  @JsonKey(name: 'offer_expires_at')
  final String? offerExpiresAt;
  final Pickup pickup;
  final Dropoff? dropoff;
  final Customer? customer;
  final List<Items> items;
  final Payment payment;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'code_attempts_left')
  final int? codeAttemptsLeft;
  final String? earning;
  final Flags flags;
  final Fail? fail;
  final Handover? handover;
  final Times times;
  @JsonKey(name: 'food_lost_at')
  final String? foodLostAt;
  @JsonKey(name: 'food_lost_charged')
  final String? foodLostCharged;

  Map<String, Object?> toJson() => _$DeliveriesToJson(this);
}

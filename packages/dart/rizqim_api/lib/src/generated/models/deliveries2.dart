// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';
import 'pickup4.dart';
import 'dropoff4.dart';
import 'customer4.dart';
import 'items4.dart';
import 'payment4.dart';
import 'confirmation_mode.dart';
import 'flags4.dart';
import 'fail4.dart';
import 'handover4.dart';
import 'times4.dart';
import 'courier4.dart';

part 'deliveries2.g.dart';

@JsonSerializable()
class Deliveries2 {
  const Deliveries2({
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
    required this.courier,
    required this.lastContactS,
  });

  factory Deliveries2.fromJson(Map<String, Object?> json) =>
      _$Deliveries2FromJson(json);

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
  final Pickup4 pickup;
  final Dropoff4? dropoff;
  final Customer4? customer;
  final List<Items4> items;
  final Payment4 payment;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'code_attempts_left')
  final int? codeAttemptsLeft;
  final String? earning;
  final Flags4 flags;
  final Fail4? fail;
  final Handover4? handover;
  final Times4 times;
  @JsonKey(name: 'food_lost_at')
  final String? foodLostAt;
  @JsonKey(name: 'food_lost_charged')
  final String? foodLostCharged;
  final Courier4? courier;
  @JsonKey(name: 'last_contact_s')
  final int? lastContactS;

  Map<String, Object?> toJson() => _$Deliveries2ToJson(this);
}

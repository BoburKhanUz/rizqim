// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';
import 'pickup7.dart';
import 'dropoff7.dart';
import 'customer7.dart';
import 'items7.dart';
import 'payment7.dart';
import 'confirmation_mode.dart';
import 'flags7.dart';
import 'fail7.dart';
import 'handover7.dart';
import 'times7.dart';
import 'store5.dart';

part 'delivery2.g.dart';

@JsonSerializable()
class Delivery2 {
  const Delivery2({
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
    required this.store,
  });

  factory Delivery2.fromJson(Map<String, Object?> json) =>
      _$Delivery2FromJson(json);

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
  final Pickup7 pickup;
  final Dropoff7? dropoff;
  final Customer7? customer;
  final List<Items7> items;
  final Payment7 payment;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'code_attempts_left')
  final int? codeAttemptsLeft;
  final String? earning;
  final Flags7 flags;
  final Fail7? fail;
  final Handover7? handover;
  final Times7 times;
  @JsonKey(name: 'food_lost_at')
  final String? foodLostAt;
  @JsonKey(name: 'food_lost_charged')
  final String? foodLostCharged;
  final Store5 store;

  Map<String, Object?> toJson() => _$Delivery2ToJson(this);
}

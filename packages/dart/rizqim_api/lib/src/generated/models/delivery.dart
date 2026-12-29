// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';
import 'pickup3.dart';
import 'dropoff3.dart';
import 'customer3.dart';
import 'items3.dart';
import 'payment3.dart';
import 'confirmation_mode.dart';
import 'flags3.dart';
import 'fail3.dart';
import 'handover3.dart';
import 'times3.dart';

part 'delivery.g.dart';

@JsonSerializable()
class Delivery {
  const Delivery({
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

  factory Delivery.fromJson(Map<String, Object?> json) =>
      _$DeliveryFromJson(json);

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
  final Pickup3 pickup;
  final Dropoff3? dropoff;
  final Customer3? customer;
  final List<Items3> items;
  final Payment3 payment;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'code_attempts_left')
  final int? codeAttemptsLeft;
  final String? earning;
  final Flags3 flags;
  final Fail3? fail;
  final Handover3? handover;
  final Times3 times;
  @JsonKey(name: 'food_lost_at')
  final String? foodLostAt;
  @JsonKey(name: 'food_lost_charged')
  final String? foodLostCharged;

  Map<String, Object?> toJson() => _$DeliveryToJson(this);
}

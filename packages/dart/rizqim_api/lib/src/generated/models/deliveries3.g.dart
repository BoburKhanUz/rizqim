// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'deliveries3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Deliveries3 _$Deliveries3FromJson(Map<String, dynamic> json) => Deliveries3(
  uuid: json['uuid'] as String,
  orderUuid: json['order_uuid'] as String,
  orderCode: json['order_code'] as String,
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
  sequence: (json['sequence'] as num).toInt(),
  offerExpiresAt: json['offer_expires_at'] as String?,
  pickup: Pickup5.fromJson(json['pickup'] as Map<String, dynamic>),
  dropoff: json['dropoff'] == null
      ? null
      : Dropoff5.fromJson(json['dropoff'] as Map<String, dynamic>),
  customer: json['customer'] == null
      ? null
      : Customer5.fromJson(json['customer'] as Map<String, dynamic>),
  items: (json['items'] as List<dynamic>)
      .map((e) => Items5.fromJson(e as Map<String, dynamic>))
      .toList(),
  payment: Payment5.fromJson(json['payment'] as Map<String, dynamic>),
  confirmation: ConfirmationMode.fromJson(json['confirmation'] as String),
  codeAttemptsLeft: (json['code_attempts_left'] as num?)?.toInt(),
  earning: json['earning'] as String?,
  flags: Flags5.fromJson(json['flags'] as Map<String, dynamic>),
  fail: json['fail'] == null
      ? null
      : Fail5.fromJson(json['fail'] as Map<String, dynamic>),
  handover: json['handover'] == null
      ? null
      : Handover5.fromJson(json['handover'] as Map<String, dynamic>),
  times: Times5.fromJson(json['times'] as Map<String, dynamic>),
  foodLostAt: json['food_lost_at'] as String?,
  foodLostCharged: json['food_lost_charged'] as String?,
  store: Store3.fromJson(json['store'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Deliveries3ToJson(Deliveries3 instance) =>
    <String, dynamic>{
      'uuid': instance.uuid,
      'order_uuid': instance.orderUuid,
      'order_code': instance.orderCode,
      'state': instance.state,
      'version': instance.version,
      'sequence': instance.sequence,
      'offer_expires_at': instance.offerExpiresAt,
      'pickup': instance.pickup,
      'dropoff': instance.dropoff,
      'customer': instance.customer,
      'items': instance.items,
      'payment': instance.payment,
      'confirmation': instance.confirmation,
      'code_attempts_left': instance.codeAttemptsLeft,
      'earning': instance.earning,
      'flags': instance.flags,
      'fail': instance.fail,
      'handover': instance.handover,
      'times': instance.times,
      'food_lost_at': instance.foodLostAt,
      'food_lost_charged': instance.foodLostCharged,
      'store': instance.store,
    };

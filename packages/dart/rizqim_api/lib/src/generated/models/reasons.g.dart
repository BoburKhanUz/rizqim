// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'reasons.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Reasons _$ReasonsFromJson(Map<String, dynamic> json) => Reasons(
  kind: StoryReasonKind.fromJson(json['kind'] as String),
  amount: json['amount'] as String,
  name: json['name'] as String?,
  branch: json['branch'] as String?,
  channel: json['channel'] == null
      ? null
      : StoryChannel.fromJson(json['channel'] as String),
  at: json['at'] as String?,
  quantity: json['quantity'] as String?,
  baseQuantity: json['base_quantity'] as String?,
  unit: json['unit'] == null ? null : MenuUnit.fromJson(json['unit'] as String),
  count: (json['count'] as num?)?.toInt(),
  baseCount: (json['base_count'] as num?)?.toInt(),
  price: json['price'] as String?,
  basePrice: json['base_price'] as String?,
);

Map<String, dynamic> _$ReasonsToJson(Reasons instance) => <String, dynamic>{
  'kind': instance.kind,
  'amount': instance.amount,
  'name': instance.name,
  'branch': instance.branch,
  'channel': instance.channel,
  'at': instance.at,
  'quantity': instance.quantity,
  'base_quantity': instance.baseQuantity,
  'unit': instance.unit,
  'count': instance.count,
  'base_count': instance.baseCount,
  'price': instance.price,
  'base_price': instance.basePrice,
};

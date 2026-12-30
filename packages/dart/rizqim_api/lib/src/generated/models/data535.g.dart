// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data535.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data535 _$Data535FromJson(Map<String, dynamic> json) => Data535(
  status: OrderStatus.fromJson(json['status'] as String),
  allowed: json['allowed'] as bool,
  reasons: (json['reasons'] as List<dynamic>)
      .map((e) => Reasons.fromJson(e as Map<String, dynamic>))
      .toList(),
  paidAmount: json['paid_amount'] as String,
  refund: RefundRoute.fromJson(json['refund'] as String),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds18.fromJson(e as Map<String, dynamic>))
      .toList(),
  text: json['text'] as String,
  holdRequired: json['hold_required'] as bool,
);

Map<String, dynamic> _$Data535ToJson(Data535 instance) => <String, dynamic>{
  'status': instance.status,
  'allowed': instance.allowed,
  'reasons': instance.reasons,
  'paid_amount': instance.paidAmount,
  'refund': instance.refund,
  'refunds': instance.refunds,
  'text': instance.text,
  'hold_required': instance.holdRequired,
};

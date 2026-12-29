// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data528.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data528 _$Data528FromJson(Map<String, dynamic> json) => Data528(
  status: OrderStatus.fromJson(json['status'] as String),
  allowed: json['allowed'] as bool,
  reasons: (json['reasons'] as List<dynamic>)
      .map((e) => Reasons.fromJson(e as Map<String, dynamic>))
      .toList(),
  paidAmount: json['paid_amount'] as String,
  refund: RefundRoute.fromJson(json['refund'] as String),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds13.fromJson(e as Map<String, dynamic>))
      .toList(),
  text: json['text'] as String,
  holdRequired: json['hold_required'] as bool,
);

Map<String, dynamic> _$Data528ToJson(Data528 instance) => <String, dynamic>{
  'status': instance.status,
  'allowed': instance.allowed,
  'reasons': instance.reasons,
  'paid_amount': instance.paidAmount,
  'refund': instance.refund,
  'refunds': instance.refunds,
  'text': instance.text,
  'hold_required': instance.holdRequired,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ticket18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ticket18 _$Ticket18FromJson(Map<String, dynamic> json) => Ticket18(
  number: (json['number'] as num).toInt(),
  businessDate: json['business_date'] as String?,
  orderLabel: json['order_label'] as String,
  message: json['message'] as String,
);

Map<String, dynamic> _$Ticket18ToJson(Ticket18 instance) => <String, dynamic>{
  'number': instance.number,
  'business_date': instance.businessDate,
  'order_label': instance.orderLabel,
  'message': instance.message,
};

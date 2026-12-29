// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ticket16.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ticket16 _$Ticket16FromJson(Map<String, dynamic> json) => Ticket16(
  number: (json['number'] as num).toInt(),
  businessDate: json['business_date'] as String?,
  orderLabel: json['order_label'] as String,
  message: json['message'] as String,
);

Map<String, dynamic> _$Ticket16ToJson(Ticket16 instance) => <String, dynamic>{
  'number': instance.number,
  'business_date': instance.businessDate,
  'order_label': instance.orderLabel,
  'message': instance.message,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ticket19.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ticket19 _$Ticket19FromJson(Map<String, dynamic> json) => Ticket19(
  number: (json['number'] as num).toInt(),
  businessDate: json['business_date'] as String?,
  orderLabel: json['order_label'] as String,
  message: json['message'] as String,
);

Map<String, dynamic> _$Ticket19ToJson(Ticket19 instance) => <String, dynamic>{
  'number': instance.number,
  'business_date': instance.businessDate,
  'order_label': instance.orderLabel,
  'message': instance.message,
};

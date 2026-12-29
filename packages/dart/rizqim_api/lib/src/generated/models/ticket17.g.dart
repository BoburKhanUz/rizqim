// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ticket17.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ticket17 _$Ticket17FromJson(Map<String, dynamic> json) => Ticket17(
  number: (json['number'] as num).toInt(),
  businessDate: json['business_date'] as String?,
  orderLabel: json['order_label'] as String,
  message: json['message'] as String,
);

Map<String, dynamic> _$Ticket17ToJson(Ticket17 instance) => <String, dynamic>{
  'number': instance.number,
  'business_date': instance.businessDate,
  'order_label': instance.orderLabel,
  'message': instance.message,
};

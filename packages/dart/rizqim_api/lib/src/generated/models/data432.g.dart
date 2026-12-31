// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data432.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data432 _$Data432FromJson(Map<String, dynamic> json) => Data432(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal34.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data432ToJson(Data432 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

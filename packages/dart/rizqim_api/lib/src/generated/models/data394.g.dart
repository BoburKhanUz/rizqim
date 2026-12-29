// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data394.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data394 _$Data394FromJson(Map<String, dynamic> json) => Data394(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment7.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal31.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data394ToJson(Data394 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

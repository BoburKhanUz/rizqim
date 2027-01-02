// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data431.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data431 _$Data431FromJson(Map<String, dynamic> json) => Data431(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment8.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data431ToJson(Data431 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data433.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data433 _$Data433FromJson(Map<String, dynamic> json) => Data433(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal34.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data433ToJson(Data433 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

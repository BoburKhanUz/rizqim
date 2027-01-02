// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data451.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data451 _$Data451FromJson(Map<String, dynamic> json) => Data451(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal34.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data451ToJson(Data451 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

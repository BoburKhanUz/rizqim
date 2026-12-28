// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data373.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data373 _$Data373FromJson(Map<String, dynamic> json) => Data373(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment6.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal30.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data373ToJson(Data373 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

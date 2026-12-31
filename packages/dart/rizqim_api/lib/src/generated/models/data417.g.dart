// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data417.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data417 _$Data417FromJson(Map<String, dynamic> json) => Data417(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment8.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data417ToJson(Data417 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

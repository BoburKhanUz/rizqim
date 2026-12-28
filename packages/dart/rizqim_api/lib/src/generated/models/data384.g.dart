// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data384.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data384 _$Data384FromJson(Map<String, dynamic> json) => Data384(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment5.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal29.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data384ToJson(Data384 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

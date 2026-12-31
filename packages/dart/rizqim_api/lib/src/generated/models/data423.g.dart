// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data423.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data423 _$Data423FromJson(Map<String, dynamic> json) => Data423(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment8.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data423ToJson(Data423 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};

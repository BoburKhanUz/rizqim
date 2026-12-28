// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data370.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data370 _$Data370FromJson(Map<String, dynamic> json) => Data370(
  booking: Booking.fromJson(json['booking'] as Map<String, dynamic>),
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data370ToJson(Data370 instance) => <String, dynamic>{
  'booking': instance.booking,
  'order': instance.order,
};

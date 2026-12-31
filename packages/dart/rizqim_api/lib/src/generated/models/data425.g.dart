// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data425.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data425 _$Data425FromJson(Map<String, dynamic> json) => Data425(
  booking: Booking.fromJson(json['booking'] as Map<String, dynamic>),
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data425ToJson(Data425 instance) => <String, dynamic>{
  'booking': instance.booking,
  'order': instance.order,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data410.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data410 _$Data410FromJson(Map<String, dynamic> json) => Data410(
  booking: Booking.fromJson(json['booking'] as Map<String, dynamic>),
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data410ToJson(Data410 instance) => <String, dynamic>{
  'booking': instance.booking,
  'order': instance.order,
};

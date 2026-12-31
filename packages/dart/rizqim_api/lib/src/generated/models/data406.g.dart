// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data406.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data406 _$Data406FromJson(Map<String, dynamic> json) => Data406(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data406ToJson(Data406 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};

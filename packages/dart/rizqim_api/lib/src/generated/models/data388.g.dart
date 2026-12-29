// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data388.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data388 _$Data388FromJson(Map<String, dynamic> json) => Data388(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data388ToJson(Data388 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};

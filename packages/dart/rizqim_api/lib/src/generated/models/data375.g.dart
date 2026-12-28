// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data375.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data375 _$Data375FromJson(Map<String, dynamic> json) => Data375(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data375ToJson(Data375 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};

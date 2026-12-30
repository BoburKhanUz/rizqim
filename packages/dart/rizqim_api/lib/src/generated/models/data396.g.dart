// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data396.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data396 _$Data396FromJson(Map<String, dynamic> json) => Data396(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data396ToJson(Data396 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};

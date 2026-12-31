// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data421.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data421 _$Data421FromJson(Map<String, dynamic> json) => Data421(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data421ToJson(Data421 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};

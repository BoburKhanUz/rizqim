// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'consent.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Consent _$ConsentFromJson(Map<String, dynamic> json) => Consent(
  askedAt: json['asked_at'] as String?,
  givenAt: json['given_at'] as String?,
);

Map<String, dynamic> _$ConsentToJson(Consent instance) => <String, dynamic>{
  'asked_at': instance.askedAt,
  'given_at': instance.givenAt,
};

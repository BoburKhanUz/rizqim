// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data327.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data327 _$Data327FromJson(Map<String, dynamic> json) => Data327(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data327ToJson(Data327 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

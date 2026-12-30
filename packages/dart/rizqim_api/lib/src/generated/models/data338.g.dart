// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data338.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data338 _$Data338FromJson(Map<String, dynamic> json) => Data338(
  already: json['already'] as bool,
  receipt: Receipt3.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data338ToJson(Data338 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

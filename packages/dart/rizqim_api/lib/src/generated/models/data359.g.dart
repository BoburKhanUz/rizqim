// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data359.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data359 _$Data359FromJson(Map<String, dynamic> json) => Data359(
  already: json['already'] as bool,
  receipt: Receipt3.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data359ToJson(Data359 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

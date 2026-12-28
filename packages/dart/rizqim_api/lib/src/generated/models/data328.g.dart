// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data328.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data328 _$Data328FromJson(Map<String, dynamic> json) => Data328(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data328ToJson(Data328 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

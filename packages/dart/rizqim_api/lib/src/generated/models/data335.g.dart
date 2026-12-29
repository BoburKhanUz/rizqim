// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data335.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data335 _$Data335FromJson(Map<String, dynamic> json) => Data335(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data335ToJson(Data335 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data366.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data366 _$Data366FromJson(Map<String, dynamic> json) => Data366(
  already: json['already'] as bool,
  receipt: Receipt3.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data366ToJson(Data366 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

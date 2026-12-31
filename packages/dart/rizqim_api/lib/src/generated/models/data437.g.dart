// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data437.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data437 _$Data437FromJson(Map<String, dynamic> json) => Data437(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data437ToJson(Data437 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};

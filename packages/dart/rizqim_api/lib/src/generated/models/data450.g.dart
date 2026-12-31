// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data450.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data450 _$Data450FromJson(Map<String, dynamic> json) => Data450(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data450ToJson(Data450 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};

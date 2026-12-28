// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data392.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data392 _$Data392FromJson(Map<String, dynamic> json) => Data392(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data392ToJson(Data392 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};

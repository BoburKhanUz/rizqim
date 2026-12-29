// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data408.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data408 _$Data408FromJson(Map<String, dynamic> json) => Data408(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data408ToJson(Data408 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data418.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data418 _$Data418FromJson(Map<String, dynamic> json) => Data418(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data418ToJson(Data418 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};

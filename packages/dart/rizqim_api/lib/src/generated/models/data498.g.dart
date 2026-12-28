// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data498.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data498 _$Data498FromJson(Map<String, dynamic> json) => Data498(
  user: User35.fromJson(json['user'] as Map<String, dynamic>),
  store: Store7.fromJson(json['store'] as Map<String, dynamic>),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches6.fromJson(e as Map<String, dynamic>))
      .toList(),
  linkedStores: (json['linked_stores'] as List<dynamic>)
      .map((e) => LinkedStores.fromJson(e as Map<String, dynamic>))
      .toList(),
  permissions: (json['permissions'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  features: Features.fromJson(json['features'] as Map<String, dynamic>),
  alert: Alert.fromJson(json['alert'] as Map<String, dynamic>),
  app: App.fromJson(json['app'] as Map<String, dynamic>),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data498ToJson(Data498 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'branches': instance.branches,
  'linked_stores': instance.linkedStores,
  'permissions': instance.permissions,
  'features': instance.features,
  'alert': instance.alert,
  'app': instance.app,
  'server_time': instance.serverTime,
};
